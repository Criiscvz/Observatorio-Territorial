<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('legacy-publication-crud')]
final class LegacyPublicationUsageTest extends TestCase
{
    use RefreshDatabase;

    /** @var resource */
    private $stream;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stream = fopen('php://memory', 'w+');
        config(['logging.channels.legacy_publication_usage.handler_with.stream' => $this->stream]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        fclose($this->stream);
    }

    public function test_records_every_legacy_crud_operation_at_info_even_when_default_logging_is_warning(): void
    {
        config([
            'observability.legacy_publication_usage' => true,
            'logging.default' => 'stderr',
            'logging.channels.stderr.level' => 'warning',
        ]);

        $id = 'b999537f-1b8f-480f-a9de-76258e501266';
        $expected = [];
        foreach (['api/articulos', 'api/reportes'] as $collection) {
            foreach ([['GET', false, 200], ['GET', true, 404], ['POST', false, 401], ['PUT', true, 401], ['DELETE', true, 401]] as [$method, $isDetail, $status]) {
                $this->withHeader('X-Request-ID', 'request-id-private-fixture')
                    ->json($method, '/'.$collection.($isDetail ? '/'.$id : ''))
                    ->assertStatus($status);
                $expected[] = ['status' => $status, 'method' => $method, 'route' => $collection.($isDetail ? '/{id}' : '')];
            }
        }

        $this->assertSame($expected, array_column($this->records(), 'context'));
    }

    public function test_measurement_is_disabled_until_enabled_and_excludes_other_routes(): void
    {
        $this->getJson('/api/articulos')->assertOk();
        $this->assertSame([], $this->records());

        config(['observability.legacy_publication_usage' => true, 'filesystems.default' => 'legacy-usage-test']);
        Storage::fake('legacy-usage-test');
        $this->getJson('/api/publico/publicaciones')->assertOk();
        $this->getJson('/api/reportes/fichas/fixture.pdf')->assertNotFound();
        $this->getJson('/api/articulos/not-a-uuid')->assertNotFound();
        $this->assertSame([], $this->records());
    }

    public function test_measurement_logs_only_the_server_generated_request_id_and_safe_fields(): void
    {
        config([
            'observability.enabled' => true,
            'observability.sample_rate' => 0,
            'observability.legacy_publication_usage' => true,
            'logging.default' => 'null',
        ]);
        Log::channel('legacy_publication_usage')->withContext(['email' => 'private-fixture@example.test']);

        $response = $this->withHeaders(['X-Request-ID' => 'client-private-id', 'User-Agent' => 'private-client'])
            ->postJson('/api/articulos?filter=private-query', ['titulo' => 'private-body']);
        $response->assertUnauthorized();
        $requestId = $response->headers->get('X-Request-ID');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $requestId);
        $this->assertSame([
            'request_id' => $requestId,
            'status' => 401,
            'method' => 'POST',
            'route' => 'api/articulos',
        ], $this->records()[0]['context']);
    }

    public function test_measurement_stops_at_the_configured_utc_deadline(): void
    {
        config([
            'observability.legacy_publication_usage' => true,
            'observability.legacy_publication_usage_until' => '2026-12-08T21:00:00Z',
        ]);

        $this->travelTo(Carbon::parse('2026-12-08T15:59:59-05:00'));
        $this->getJson('/api/articulos')->assertOk();
        $this->assertCount(1, $this->records());

        $this->travelTo(Carbon::parse('2026-12-08T16:00:00-05:00'));
        $this->getJson('/api/reportes')->assertOk();
        $this->assertCount(1, $this->records());

        config(['observability.legacy_publication_usage_until' => '2027-02-30T21:00:00Z']);
        $this->getJson('/api/reportes')->assertOk();
        $this->assertCount(1, $this->records());
    }

    private function records(): array
    {
        rewind($this->stream);
        $text = stream_get_contents($this->stream);
        $this->assertStringNotContainsString('private', $text);

        if ($text === '') {
            return [];
        }

        $records = array_map(fn (string $line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR), explode("\n", trim($text)));
        foreach ($records as $record) {
            $this->assertSame('LEGACY_PUBLICATION_REQUEST', $record['message']);
            $this->assertEmpty($record['extra']);
        }

        return $records;
    }
}
