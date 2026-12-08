import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { spawnSync } from 'node:child_process';
import { mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import test from 'node:test';
import { requireScanner, scanAllReachableHistory, scanDirectory, scanHistory, trackedSnapshot } from './scan-secrets.mjs';
import { scanCredentialHistory } from './audit-credential-history.mjs';

requireScanner(); // Never silently skip the scanner's regression tests.
const fakeGithubToken = () => 'ghp_' + randomBytes(18).toString('hex');
const publicPowerBi = () => 'https://app.powerbi.com/view?r=' + Buffer.from(JSON.stringify({
  k: '00000000-0000-4000-8000-000000000001',
  t: '00000000-0000-4000-8000-000000000002', c: 4,
})).toString('base64');

async function fixture(files, check) {
  const directory = await mkdtemp(join(tmpdir(), 'observatorio-scan-fixture-'));
  try {
    for (const [path, source] of Object.entries(files)) {
      const target = join(directory, path);
      await mkdir(dirname(target), { recursive: true });
      await writeFile(target, source);
    }
    await check(directory);
  } finally {
    await rm(directory, { recursive: true, force: true });
  }
}

test('a clean template passes', async () => {
  await fixture({ 'example.txt': 'DB_PASSWORD=\nAWS_SECRET_ACCESS_KEY=\n' }, async directory => {
    assert.deepEqual(await scanDirectory(directory), []);
  });
});

test('generated canaries fail without exposing source or secret values', async () => {
  const canary = fakeGithubToken();
  await fixture({ 'source.js': `const token = '${canary}';\n` }, async directory => {
    const findings = await scanDirectory(directory);
    assert(findings.some(item => item.rule === 'github-pat'));
    assert(findings.every(item => Object.keys(item).sort().join(',') === 'file,line,rule'));
    assert(!JSON.stringify(findings).includes(canary));
  });
});

test('inline allow comments cannot bypass the scanner', async () => {
  await fixture({ 'source.js': `const token = '${fakeGithubToken()}'; // gitleaks:allow\n` }, async directory => {
    assert((await scanDirectory(directory)).length > 0);
  });
});

test('canaries in tests and docs are not directory-allowlisted', async () => {
  await fixture({ 'backend/tests/extra.php': `<?php $token = '${fakeGithubToken()}';`,
    'docs/example.md': `token=${fakeGithubToken()}\n` }, async directory => {
    const findings = await scanDirectory(directory);
    assert(findings.some(item => item.file === 'backend/tests/extra.php'));
    assert(findings.some(item => item.file === 'docs/example.md'));
  });
});

test('the reviewed public Power BI view URL passes only at the exact seeder path', async () => {
  const line = `            '${publicPowerBi()}',\n`;
  await fixture({ 'backend/database/seeders/ReporteArticuloSeeder.php': line }, async directory => {
    assert.deepEqual(await scanDirectory(directory), []);
  });
  await fixture({ 'backend/database/seeders/OtherSeeder.php': line }, async directory => {
    assert((await scanDirectory(directory)).some(item => item.rule === 'grafana-api-key'));
  });
});

test('the exception does not hide unrelated credentials in the same seeder', async () => {
  await fixture({ 'backend/database/seeders/ReporteArticuloSeeder.php':
    `'${publicPowerBi()}',\n$token = '${fakeGithubToken()}';\n` }, async directory => {
    assert((await scanDirectory(directory)).some(item => item.rule === 'github-pat'));
  });
});

test('the exception does not allow a Grafana-shaped token outside a public URL line', async () => {
  const payload = publicPowerBi().split('?r=')[1];
  await fixture({ 'backend/database/seeders/ReporteArticuloSeeder.php': `$token = '${payload}';\n` }, async directory => {
    assert((await scanDirectory(directory)).some(item => item.rule === 'grafana-api-key'));
  });
});

test('the tracked snapshot excludes an untracked environment file and private output', async () => {
  await fixture({ 'source.txt': 'clean source\n', '.env': `TOKEN=${fakeGithubToken()}\n`,
    'backend/storage/app/private/notes.txt': fakeGithubToken() }, async directory => {
    for (const args of [['init', '--quiet'], ['add', '--', 'source.txt']]) {
      const result = spawnSync('git', args, { cwd: directory, encoding: 'utf8' });
      assert.equal(result.status, 0, 'Synthetic Git fixture failed.');
    }
    const snapshot = await trackedSnapshot(directory);
    try {
      assert.equal(await readFile(join(snapshot, 'source.txt'), 'utf8'), 'clean source\n');
      await assert.rejects(readFile(join(snapshot, '.env')), { code: 'ENOENT' });
      await assert.rejects(readFile(join(snapshot, 'backend/storage/app/private/notes.txt')), { code: 'ENOENT' });
      assert.deepEqual(await scanDirectory(snapshot), []);
    } finally {
      await rm(snapshot, { recursive: true, force: true });
    }
  });
});

test('history scans detect a removed canary even when a text converter is unavailable', async () => {
  await fixture({ 'source.txt': 'clean source\n',
    '.gitattributes': 'source.txt diff=synthetic-document\n' }, async directory => {
    const git = args => {
      const result = spawnSync('git', ['-c', 'user.name=CI Fixture', '-c', 'user.email=ci@example.test', ...args],
        { cwd: directory, encoding: 'utf8' });
      assert.equal(result.status, 0, 'Synthetic Git history fixture failed.');
      return result.stdout.trim();
    };
    git(['init', '--quiet']);
    git(['config', 'diff.synthetic-document.textconv', 'observatorio-textconv-fixture-not-installed']);
    git(['add', '--', 'source.txt', '.gitattributes']);
    git(['commit', '--quiet', '-m', 'clean fixture']);
    const base = git(['rev-parse', 'HEAD']);
    const canary = fakeGithubToken();
    await writeFile(join(directory, 'source.txt'), `token=${canary}\n`);
    git(['commit', '--quiet', '-am', 'introduce synthetic canary']);
    await writeFile(join(directory, 'source.txt'), 'clean source\n');
    git(['commit', '--quiet', '-am', 'remove synthetic canary']);
    const head = git(['rev-parse', 'HEAD']);
    assert.deepEqual(await scanDirectory(directory), []);
    for (const findings of [
      await scanHistory(directory, base, head),
      await scanAllReachableHistory(directory),
    ]) {
      assert(findings.some(item => item.rule === 'github-pat' && /^[a-f0-9]{40}$/.test(item.commit)));
      assert(!JSON.stringify(findings).includes(canary));
    }
  });
});

test('untrusted or unbounded history options are rejected before scanner execution', () => {
  assert.throws(() => scanHistory('.', '--all', 'HEAD'));
  assert.throws(() => scanHistory('.', '0'.repeat(40), 'a'.repeat(40)));
});

test('a failed Git history read cannot be reported as a clean scan', async () => {
  await fixture({ 'source.txt': 'clean fixture\n' }, async directory => {
    await assert.rejects(scanAllReachableHistory(directory));
  });
});

test('the explicit history audit detects a root-commit canary removed before HEAD on another branch', async () => {
  const canary = fakeGithubToken();
  await fixture({ 'source.txt': `token=${canary}\n` }, async directory => {
    const git = args => {
      const result = spawnSync('git', ['-c', 'user.name=CI Fixture', '-c', 'user.email=ci@example.test', ...args],
        { cwd: directory, encoding: 'utf8' });
      assert.equal(result.status, 0, 'Synthetic Git history fixture failed.');
    };
    git(['init', '--quiet']);
    git(['add', '--', 'source.txt']);
    git(['commit', '--quiet', '-m', 'root canary']);
    git(['branch', 'historical-fixture']);
    await writeFile(join(directory, 'source.txt'), 'clean\n');
    git(['commit', '--quiet', '-am', 'remove canary']);
    const findings = await scanAllReachableHistory(directory);
    assert(findings.some(item => item.rule === 'github-pat' && /^[a-f0-9]{40}$/.test(item.commit)));
    assert(findings.every(item => Object.keys(item).sort().join(',') === 'commit,file,line,rule'));
    assert(!JSON.stringify(findings).includes(canary));
  });
});

test('the history inventory detects a removed low-entropy password example without returning its value', async () => {
  const synthetic = 'synthetic-local-fixture-only';
  await fixture({ 'docs/config.md': `DB_PASSWORD=${synthetic}\n` }, async directory => {
    const git = args => {
      const result = spawnSync('git', ['-c', 'user.name=CI Fixture', '-c', 'user.email=ci@example.test', ...args],
        { cwd: directory, encoding: 'utf8' });
      assert.equal(result.status, 0, 'Synthetic history fixture failed.');
    };
    git(['init', '--quiet']);
    git(['add', '--', 'docs/config.md']);
    git(['commit', '--quiet', '-m', 'synthetic configuration']);
    await writeFile(join(directory, 'docs/config.md'), 'DB_PASSWORD=\n');
    git(['commit', '--quiet', '-am', 'remove literal']);
    const findings = scanCredentialHistory(directory);
    assert(findings.some(item => item.rule === 'literal-documentation-password' && item.file === 'docs/config.md'));
    assert(findings.every(item => Object.keys(item).sort().join(',') === 'commit,file,line,rule'));
    assert(!JSON.stringify(findings).includes(synthetic));
  });
});
