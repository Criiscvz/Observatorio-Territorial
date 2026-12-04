import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const source = (await readFile(new URL('../.github/workflows/security.yml', import.meta.url), 'utf8')).replace(/\r\n/g, '\n');
const config = await readFile(new URL('../.gitleaks.toml', import.meta.url), 'utf8');
const installer = await readFile(new URL('./install-gitleaks.mjs', import.meta.url), 'utf8');
const scanner = await readFile(new URL('./scan-secrets.mjs', import.meta.url), 'utf8');
const backendLock = JSON.parse(await readFile(new URL('../backend/composer.lock', import.meta.url), 'utf8'));
const backendDocker = await readFile(new URL('../backend/Dockerfile', import.meta.url), 'utf8');
const backendDevDocker = await readFile(new URL('../backend/Dockerfile.dev', import.meta.url), 'utf8');

test('CI uses normal pull requests and selected branch pushes, not privileged PR events', () => {
  assert.match(source, /^on:\n  pull_request:\n  push:\n    branches: \[main, deploy-gratis, pruebas-rediseno\]/m);
  assert(!/pull_request_target|workflow_run|paths-ignore|continue-on-error/.test(source));
  assert.match(source, /cancel-in-progress: true/);
});

test('CI grants only repository read access and does not consume deployment secrets', () => {
  assert.match(source, /^permissions:\n  contents: read\n/m);
  assert(!/\bwrite\b|id-token:|\$\{\{\s*secrets\.|environment:|self-hosted/.test(source.replace(/^#.*$/gm, '')));
  assert(!/\$\{\{[^}]+(?:head\.ref|title|body|client_payload)/.test(source));
  assert(!/vercel deploy|render deploy|db:seed|migrate|--ignore-platform-reqs/.test(source));
});

test('all external actions and the disposable database image are immutable references', () => {
  const uses = [...source.matchAll(/^\s*- uses: ([^\s#]+)/gm)].map(match => match[1]);
  assert.equal(uses.length, 8);
  assert(uses.every(value => /^[\w.-]+\/[\w.-]+@[a-f0-9]{40}$/.test(value)));
  assert.match(source, /image: postgres@sha256:[a-f0-9]{64}/);
  assert.match(source, /image: mongo@sha256:[a-f0-9]{64}/);
  assert.equal((source.match(/persist-credentials: false/g) ?? []).length, 4);
  assert(!/^\s+cache:|restore-keys:|upload-artifact|uses: actions\/cache@/m.test(source));
});

test('every independent job is required by a stable fail-closed result check', () => {
  for (const job of ['secrets', 'hygiene', 'backend', 'frontend', 'result']) {
    assert.match(source, new RegExp(`^  ${job}:$`, 'm'));
  }
  assert.match(source, /name: Resultado\n    if: always\(\)\n    needs: \[secrets, hygiene, backend, frontend\]/);
  assert.match(source, /job\.result !== "success"/);
  assert.equal((source.match(/timeout-minutes:/g) ?? []).length, 5);
});

test('the hygiene and scanner regression suites actually run in CI', () => {
  for (const command of ['node scripts/install-gitleaks.mjs',
    'node --test scripts/secret-scan.test.mjs', 'node scripts/scan-secrets.mjs',
    'node --test scripts/test-repository-hygiene.mjs scripts/security-workflow.test.mjs',
    'node scripts/test-docker-context-hygiene.mjs', 'node scripts/test-api-ingress.cjs']) assert(source.includes(command));
});

test('backend uses forced testing settings and only a local disposable PostgreSQL database', () => {
  for (const value of ['APP_ENV: testing', "DATABASE_URL: ''", "DB_URL: ''", "MONGODB_URI: ''",
    "DB_DATABASE: ':memory:'", 'TEST_DB_HOST: 127.0.0.1',
    'TEST_DB_DATABASE: observatorio_ci_test', "TEST_DB_PORT: ${{ job.services.postgres.ports['5432'] }}",
    'composer install --no-interaction --prefer-dist --no-progress --no-scripts --no-plugins',
    'run: composer check-platform-reqs',
    'vendor/bin/phpunit --no-progress',
    'RegistroDatoPostgresTest|EloquentRegistroDatoRepositoryTest|TestDatabaseIsolationTest']) {
    assert(source.includes(value), 'Required backend isolation or suite command is missing.');
  }
  assert(!/cp .*\.env|copy .*\.env|DATABASE_URL: \$\{\{/.test(source));
});

test('frontend uses the lockfile, non-watch tests, header regressions and production build', () => {
  for (const command of ['npm ci --no-audit --no-fund', 'npm run test:coverage',
    'npm run test:security-headers', 'npm run build:vercel', 'API_URL: /api',
    "SECURITY_CHECK_BUILD: '1'"]) assert(source.includes(command));
  assert(source.indexOf('run: npm run build:vercel') < source.indexOf('run: npm run test:security-headers'));
  assert(!/npm update|npm install/.test(source));
});

test('line coverage is measured by the existing suites and summarized without publishing raw reports', () => {
  const sqlite = source.slice(source.indexOf('name: SQLite suite'), source.indexOf('name: PostgreSQL 16 JSONB and isolation suites'));
  assert(source.includes('coverage: pcov'));
  assert(sqlite.includes('pcov.directory=$PWD/app'));
  assert(sqlite.includes('--coverage-clover="$RUNNER_TEMP/backend-coverage.xml"'));
  assert(sqlite.includes('report-line-coverage.py clover "$RUNNER_TEMP/backend-coverage.xml" --minimum 64'));
  const frontend = source.slice(source.indexOf('\n  frontend:'), source.indexOf('\n  result:'));
  assert(frontend.includes('report-line-coverage.py vitest coverage/frontend/coverage-summary.json --minimum 69'));
  assert(frontend.indexOf('run: npm run test:coverage') < frontend.indexOf('report-line-coverage.py vitest'));
  assert.equal((source.match(/shell: bash\n\s+run: python3 .* \| tee -a "\$GITHUB_STEP_SUMMARY"/g) ?? []).length, 2);
  assert(source.includes("python3 -B -m unittest discover -s scripts -p 'test_line_coverage.py'"));
});

test('dataset response contracts also run in the disposable PostgreSQL suite', () => {
  const postgres = source.slice(source.indexOf('name: PostgreSQL 16 JSONB and isolation suites'),
    source.indexOf('\n  frontend:'));
  assert(postgres.includes('TEST_DB_CONNECTION: pgsql'));
  assert(postgres.includes('DatasetResourceContractTest'));
  assert(postgres.includes('DatasetInputValidationTest'));
  assert(postgres.includes('EditorialInputValidationTest'));
  assert(postgres.includes('LegacyInputValidationTest'));
  assert(postgres.includes('StatisticsFilterLiteralTest'));
  assert(postgres.includes('ProtocolInputValidationTest'));
  assert(postgres.includes('GoogleOAuthServiceTest'));
  assert(postgres.includes('ObservatoryImportValidationTest'));
  assert(postgres.includes('ExcelReaderServiceTest'));
  assert(postgres.includes('PasswordPolicyTest'));
  assert(source.includes('php scripts/inventory-http-entrypoints.php > /tmp/observatorio-http-entrypoints.json'));
  assert(source.includes('TEST_MONGO_HOST: 127.0.0.1'));
  assert(source.includes("TEST_MONGO_PORT: ${{ job.services.mongodb.ports['27017'] }}"));
  const backendJobEnv = source.slice(source.indexOf('    env:\n      APP_ENV: testing'), source.indexOf('    defaults:'));
  assert(!backendJobEnv.includes('job.services'), 'Dynamic service ports are available only after the job starts.');
  const sqlite = source.slice(source.indexOf('name: SQLite suite'), source.indexOf('name: PostgreSQL 16 JSONB and isolation suites'));
  assert(sqlite.includes("TEST_MONGO_PORT: ${{ job.services.mongodb.ports['27017'] }}"));
  assert(postgres.includes("TEST_MONGO_PORT: ${{ job.services.mongodb.ports['27017'] }}"));
  for (const suite of ['AccountInputValidationTest', 'AdminUserPasswordTest', 'RegistrationCommunityProfileTest', 'InactiveAccountSessionTest']) {
    assert(postgres.includes(suite));
  }
});

test('the API build setter is checked before compiling the SPA and Docker image', () => {
  assert(source.includes('run: npm run test:api-build'));
  assert(source.indexOf('run: npm run test:api-build') < source.indexOf('run: npm run build:vercel'));
});

test('browser journeys are type-checked and required by the frontend gate', () => {
  const frontend = source.slice(source.indexOf('\n  frontend:'), source.indexOf('\n  result:'));
  for (const command of ['node node_modules/typescript/bin/tsc -p tsconfig.e2e.json',
    'npx --no-install playwright install --with-deps chromium --only-shell', 'npm run test:e2e']) assert(frontend.includes(command));
  assert(frontend.indexOf('tsc -p tsconfig.e2e.json') < frontend.indexOf('run: npm run test:e2e'));
  assert(!/upload-artifact|storage\/codex-local/.test(frontend), 'Browser traces stay private.');
});

test('operational health regressions remain required without a production endpoint in CI', () => {
  assert(source.includes('run: node --test scripts/check-operational-health.test.mjs'));
  assert(!source.includes('check-operational-health.mjs --url'), 'CI probes must stay synthetic, not call a hosted service.');
});

test('scanner retains default rules, redaction and no broad fixture or history suppression', () => {
  assert.match(config, /useDefault = true/);
  assert.match(config, /targetRules = \["grafana-api-key"\]/);
  assert.match(config, /condition = "AND"/);
  assert(!/disabledRules|stopwords|commits\s*=/.test(config));
  assert(!/baseline-path/.test(scanner));
  assert.match(source, /fetch-depth: 0/);
  for (const value of ['SCAN_EVENT:', 'SCAN_BASE:', 'SCAN_HEAD:']) assert(source.includes(value));
  assert(scanner.includes('--no-ext-diff'));
  for (const flag of ['--redact=100', '--ignore-gitleaks-allow', '--gitleaks-ignore-path']) {
    assert(scanner.includes(flag));
  }
  assert(installer.includes("const version = '8.30.1'"));
  assert.equal((installer.match(/sha256: '[a-f0-9]{64}'/g) ?? []).length, 2);
  assert(installer.includes('Gitleaks checksum mismatch; refusing to extract or execute.'));
});

test('quality gates run before application tests and remain required by Resultado', () => {
  for (const command of ['run: composer analyse', 'run: npm run lint', 'run: npm run test:quality']) {
    assert(source.includes(command));
  }
  assert(source.indexOf('run: composer analyse') < source.indexOf('name: SQLite suite'));
  assert(source.indexOf('run: npm run lint') < source.indexOf('run: npm run test:coverage'));
});

test('locked dependency audits cannot be omitted or replaced by a force update in CI', () => {
  for (const command of ['composer audit --locked --no-interaction', 'npm run audit:dependencies',
    'npm --prefix backend run audit:dependencies', 'node --test scripts/audit-dependencies.test.mjs']) assert(source.includes(command));
  assert(!/audit fix|--force|legacy-peer-deps/.test(source));
});

test('the temporary matcher fork is checked after installation in both gates', () => {
  for (const command of ['scripts/picomatch-contract.test.mjs', 'node scripts/verify-picomatch.mjs backend',
    'node ../scripts/verify-picomatch.mjs frontend']) assert(source.includes(command));
  assert(source.indexOf('npm --prefix backend ci') < source.indexOf('node scripts/verify-picomatch.mjs backend'));
  assert(source.indexOf('run: npm ci') < source.indexOf('node ../scripts/verify-picomatch.mjs frontend'));
});

test('the shared password policy and Unicode contracts are mandatory in CI', () => {
  assert(source.includes('scripts/password-policy-contract.test.mjs'));
});

test('the server-only verification relay has a mandatory security regression gate', () => {
  assert(source.includes('run: npm run test:verification-relay'));
});

test('the locked MongoDB library has a compatible, identical PHP driver in Docker and CI', () => {
  const library = backendLock.packages.find(pkg => pkg.name === 'mongodb/mongodb');
  const required = /^\^(\d+)\.(\d+)$/.exec(library.require['ext-mongodb']);
  assert(required, 'Review the MongoDB extension constraint before changing its format.');
  const driver = /pecl install mongodb-(\d+)\.(\d+)\.(\d+)\b/.exec(backendDocker);
  assert(driver, 'Production must install a specific, tested MongoDB driver version.');
  assert.equal(Number(driver[1]), Number(required[1]));
  assert(Number(driver[2]) >= Number(required[2]), 'The locked library needs a newer MongoDB driver.');
  const pinnedVersion = driver.slice(1).join('.');
  assert(backendDevDocker.includes(`pecl install mongodb-${pinnedVersion}`));
  assert(source.includes(`mongodb-${pinnedVersion}`));
});
