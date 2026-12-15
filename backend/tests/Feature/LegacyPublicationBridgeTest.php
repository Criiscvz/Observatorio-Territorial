<?php

namespace Tests\Feature;

use App\Application\Publicaciones\LegacyPublicationRehearsal;
use App\Application\Publicaciones\PublicPublicationCatalog;
use App\Application\Publicaciones\RehearsalPublicationCatalog;
use App\Infrastructure\Persistence\Eloquent\Models\ArticuloModel;
use App\Infrastructure\Persistence\Eloquent\Models\ReporteModel;
use App\Models\Departamento;
use App\Models\ObservatorioPublicacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\LegacyPublicationTables;
use Tests\TestCase;

class LegacyPublicationBridgeTest extends TestCase
{
    use RefreshDatabase;

    private Departamento $department;
    private User $admin;
    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        LegacyPublicationTables::retirement()->down();
        config(['publications.legacy_rehearsal_enabled' => true, 'filesystems.default' => 'phase2-rehearsal']);
        Storage::fake('phase2-rehearsal');
        app(LegacyPublicationRehearsal::class)->prepare();
        $this->department = Departamento::create(['nombre' => 'Adapter fixture', 'codigo_interno' => 'BRIDGE', 'publico' => true]);
        $this->admin = User::factory()->create(['rol' => 'ADMIN']);
        $this->editor = User::factory()->create(['rol' => 'EDITOR']);
        $this->editor->departamentos()->attach($this->department->id, ['id' => (string) Str::uuid(), 'rol' => 'EDITOR']);
    }

    private function convert(string $source = 'articulos', array $extra = []): array
    {
        $model = $source === 'articulos'
            ? ArticuloModel::create(['titulo' => 'Original article', 'descripcion' => 'Original description', 'autor' => 'First author',
                'enlace' => 'https://example.test/article', 'fecha_recepcion' => '2026-09-01', 'estado' => 'PUBLICADO',
                'departamento_id' => $this->department->id, 'fecha_publicacion' => '2026-09-10', ...$extra])
            : ReporteModel::create(['nombre_indicador' => 'Original report', 'descripcion_indicador' => 'Report description',
                'departamento_id' => $this->department->id, 'fecha_publicacion' => '2026-09-10',
                'link_url' => 'https://app.powerbi.com/view?r=synthetic', 'ficha_indicador' => '/api/reportes/fichas/bridge.pdf', ...$extra]);
        Storage::disk('phase2-rehearsal')->put('public/fichas/bridge.pdf', "%PDF-1.4\nOriginal fixture\n%%EOF");
        $decision = ['source' => $source, 'id' => $model->id,
            'source_sha256' => LegacyPublicationRehearsal::fingerprint((array) DB::table($source)->where('id', $model->id)->first()),
            'target_id' => (string) Str::uuid(), 'codigo' => ($source === 'articulos' ? 'ART-MIG-' : 'REP-MIG-').$model->id,
            'owner_id' => $this->editor->id, 'owner_decision' => 'Explicit synthetic owner for adapter tests.',
            'preservation_decision' => 'Keep original privacy and deletion constraints.',
            ...($source === 'reportes' ? ['estado' => 'PUBLICACION', 'state_decision' => 'Explicit approval in this synthetic fixture.',
                'file' => ['source' => 'public/fichas/bridge.pdf', 'sha256' => hash('sha256', "%PDF-1.4\nOriginal fixture\n%%EOF")]] : [])];
        $plan = ['version' => 1, 'batch_id' => (string) Str::uuid(), 'records' => [$decision]];
        app(LegacyPublicationRehearsal::class)->apply($plan);
        return [$model, ObservatorioPublicacion::findOrFail($decision['target_id']), $plan];
    }

    public static function legacyTableStates(): array
    {
        return [
            'legacy tables retained' => [false],
            'both legacy tables absent' => [true],
        ];
    }

    public function test_reconciled_catalog_preserves_results_counts_and_category_after_switching_sources(): void
    {
        $category = (string) Str::uuid();
        DB::table('categorias_dataset')->insert(['id' => $category, 'nombre' => 'Investigación', 'codigo' => 'bridge-reconciliation']);
        [, $article] = $this->convert('articulos', ['categoria_id' => $category]);
        $this->convert('articulos', ['visibilidad' => 'privado']);
        $this->convert('reportes', ['visibilidad' => 'suscriptor']);

        $catalog = '/api/publico/publicaciones';
        $stats = '/api/publico/estadisticas';
        $this->app->bind(PublicPublicationCatalog::class, RehearsalPublicationCatalog::class);
        $combined = $this->getJson($catalog)->assertOk()->assertJsonPath('meta.total', 2);
        $totals = $this->getJson($stats)->assertOk()->assertJsonPath('articulos', 1)->assertJsonPath('reportes', 1);

        $this->app->bind(PublicPublicationCatalog::class);
        $this->getJson($catalog)->assertOk()->assertExactJson($combined->json());
        $this->getJson($stats)->assertOk()->assertExactJson($totals->json());
        $this->getJson($catalog.'?categoria_id='.$category)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $article->id)->assertJsonPath('data.0.categoria.nombre', 'Investigación')
            ->assertJsonPath('data.0.fecha_recepcion', '2026-09-01');

        ArticuloModel::create(['departamento_id' => $this->department->id, 'titulo' => 'Pendiente de convertir', 'estado' => 'PUBLICADO']);
        $this->getJson($catalog)->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertSame(3, app(RehearsalPublicationCatalog::class)->query()->count());
    }

    public function test_editorial_updates_keep_the_mapped_identity_and_original_record(): void
    {
        [$old, $p, $plan] = $this->convert();
        $before = $old->fresh()->getAttributes();
        Sanctum::actingAs($this->editor);
        $this->patchJson('/api/departamentos/publicaciones/'.$p->id, [
            'titulo' => 'Edited through current form', 'fecha_publicacion' => '2026-09-10',
            'autores' => ['First author', 'Second author'], 'descripcion' => 'Updated description', 'fuente' => 'New source',
        ])->assertOk()->assertJsonPath('data.id', $p->id);
        $this->getJson('/api/publico/publicaciones')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $p->id)->assertJsonPath('data.0.titulo', 'Edited through current form')
            ->assertJsonPath('data.0.autores.1', 'Second author')->assertJsonPath('data.0.descripcion', 'Updated description')
            ->assertJsonPath('data.0.fuente', 'New source');
        $this->assertSame($before, $old->fresh()->getAttributes());
        $this->assertDatabaseCount('observatorio_publicaciones', 1);
        $this->assertDatabaseCount('publication_origins', 1);
        $blocked = false;
        try { app(LegacyPublicationRehearsal::class)->rollback($plan['batch_id']); } catch (\Throwable) { $blocked = true; }
        $this->assertTrue($blocked, 'Recovery must not discard subsequent edits.');
    }

    public function test_editorial_permissions_rejection_and_revocation_apply_to_a_converted_article(): void
    {
        [, $p] = $this->convert();
        $url = '/api/departamentos/publicaciones/'.$p->id;
        $details = '/api/departamentos/'.$this->department->id.'/biblioteca/publicaciones/'.$p->id;
        $edit = ['titulo' => 'Reviewed', 'fecha_publicacion' => '2026-09-10'];
        $other = User::factory()->create(['rol' => 'EDITOR']);
        $other->departamentos()->attach($this->department->id, ['id' => (string) Str::uuid(), 'rol' => 'EDITOR']);
        Sanctum::actingAs($other);
        $this->patchJson($url, $edit)->assertForbidden();
        $supervisor = User::withoutEvents(fn () => User::factory()->create(['rol' => 'ADMIN_OBSERVATORIO']));
        $supervisor->departamentos()->attach($this->department->id, ['id' => (string) Str::uuid(), 'rol' => 'ADMIN', 'puede_revisar' => true]);
        Sanctum::actingAs($supervisor);
        $this->assertTrue($supervisor->canReadPublicationForManagement($p));
        $this->patchJson($url, [...$edit, 'estado' => 'RECHAZADO'])->assertUnprocessable()
            ->assertJsonValidationErrors('observacion_revision');
        $this->patchJson($url, [...$edit, 'estado' => 'RECHAZADO', 'observacion_revision' => 'Synthetic rejection reason'])->assertOk();
        Sanctum::actingAs($this->editor);
        $this->patchJson($url, $edit)->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->getJson($details)->assertOk()->assertJsonPath('data.estado', 'RECHAZADO');
        Sanctum::actingAs($supervisor);
        $supervisor->departamentos()->updateExistingPivot($this->department->id, ['puede_revisar' => false]);
        $this->patchJson($url, $edit)->assertForbidden();
        $this->editor->departamentos()->detach($this->department->id);
        Sanctum::actingAs($this->editor);
        $this->getJson($details)->assertNotFound();
    }

    public function test_old_ficha_serves_current_pdf_and_preserves_original_after_replacement(): void
    {
        [$old, $p] = $this->convert('reportes');
        Sanctum::actingAs($this->editor);
        $pdf = "%PDF-1.4\nReplacement fixture\n%%EOF";
        $this->call('PATCH', '/api/departamentos/publicaciones/'.$p->id, ['titulo' => 'New report title',
            'fecha_publicacion' => '2026-09-10', 'link_url' => $p->link_url], [], [
            'archivo' => UploadedFile::fake()->createWithContent('replacement.pdf', $pdf),
        ], ['HTTP_ACCEPT' => 'application/json'])->assertOk();
        $p->refresh();
        $this->assertStringStartsWith('publicaciones/'.$this->department->id.'/', $p->archivo_pdf);
        $this->get('/api/reportes/fichas/bridge.pdf')->assertOk()->assertStreamedContent($pdf);
        $this->get('/api/departamentos/publicaciones/'.$p->id.'/download')->assertOk()->assertStreamedContent($pdf);
        $this->assertSame('/api/reportes/fichas/bridge.pdf', $old->fresh()->ficha_indicador);
        $this->assertSame("%PDF-1.4\nOriginal fixture\n%%EOF", Storage::disk('phase2-rehearsal')->get('public/fichas/bridge.pdf'));
        $this->assertDatabaseCount('observatorio_publicaciones', 1);
        $p->update(['link_url' => 'https://tenant.sharepoint.com/private-document',
            'sharepoint_url' => 'https://tenant.sharepoint.com/private-document', 'sharepoint_file_id' => 'synthetic-internal-id']);
        $row = $this->getJson('/api/publico/publicaciones?tipo=REPORTE')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.link_url', null)->json('data.0');
        foreach (['sharepoint_file_id', 'archivo_pdf', 'source_snapshot', 'decisions'] as $field) {
            $this->assertArrayNotHasKey($field, $row);
        }
    }

    public function test_editorial_deletion_keeps_identity_and_prevents_source_resurrection(): void
    {
        [$old, $p] = $this->convert('reportes');
        Sanctum::actingAs($this->editor);
        $url = '/api/departamentos/publicaciones/'.$p->id;
        $this->deleteJson($url)->assertOk();
        $this->assertNotNull(DB::table('observatorio_publicaciones')->where('id', $p->id)->value('eliminado_legado_at'));
        $this->assertDatabaseHas('publication_origins', ['source_id' => $old->id, 'target_id' => $p->id]);
        $this->get($url.'/download')->assertNotFound();
        $this->get('/api/reportes/fichas/bridge.pdf')->assertNotFound();
        $this->assertSame(0, app(PublicPublicationCatalog::class)->query()->count());
        Storage::disk('phase2-rehearsal')->assertExists($p->archivo_pdf);
        $this->assertNotNull($old->fresh());
    }

    public function test_failed_pdf_update_rolls_back_rows_metadata_and_only_removes_the_new_copy(): void
    {
        [, $p] = $this->convert('reportes');
        $before = $p->getAttributes();
        $files = Storage::disk('phase2-rehearsal')->allFiles(); sort($files);
        Sanctum::actingAs($this->editor);
        ObservatorioPublicacion::updating(function () { throw new \RuntimeException('Synthetic write failure.'); });
        try {
            $this->call('PATCH', '/api/departamentos/publicaciones/'.$p->id, ['titulo' => 'Must roll back',
                'fecha_publicacion' => '2026-09-10', 'link_url' => $p->link_url], [], [
                'archivo' => UploadedFile::fake()->createWithContent('new.pdf', "%PDF-1.4\nFailed fixture\n%%EOF"),
            ], ['HTTP_ACCEPT' => 'application/json'])->assertStatus(500);
        } finally { ObservatorioPublicacion::flushEventListeners(); }
        $this->assertSame($before, $p->fresh()->getAttributes());
        $after = Storage::disk('phase2-rehearsal')->allFiles(); sort($after);
        $this->assertSame($files, $after);
        $this->assertDatabaseCount('publication_origins', 1);
    }

    #[DataProvider('legacyTableStates')]
    public function test_private_and_subscriber_destinations_keep_authorization_on_catalog_and_files(bool $withoutLegacyTables): void
    {
        [, $p] = $this->convert('reportes', ['visibilidad' => 'suscriptor']);
        if ($withoutLegacyTables) {
            Schema::rename('articulos', 'rehearsal_articulos');
            Schema::rename('reportes', 'rehearsal_reportes');
        }
        $download = '/api/departamentos/publicaciones/'.$p->id.'/download';
        $subscriber = User::factory()->create(['rol' => 'SUBSCRIBER']);
        $other = User::factory()->create(['rol' => 'EDITOR']);
        foreach ([null, $other, $subscriber, $this->editor] as $actor) {
            \Illuminate\Support\Facades\Auth::forgetGuards();
            if ($actor) { Sanctum::actingAs($actor); }
            $allowed = $actor?->isSubscriber() ?? false;
            $this->getJson('/api/publico/publicaciones?tipo=REPORTE')->assertOk()
                ->assertJsonPath('data.0.bloqueado', ! $allowed)
                ->assertJsonPath('data.0.download_url', $allowed ? $download : null);
            $this->get($download)->assertStatus($allowed ? 200 : 403);
            $this->get('/api/reportes/fichas/bridge.pdf')->assertStatus($allowed ? 200 : 403);
        }
        Sanctum::actingAs($this->editor);
        $this->get('/api/reportes/fichas/bridge.pdf?context=management')->assertOk();
        $p->forceFill(['visibilidad_legada' => 'privado'])->saveOrFail();
        Sanctum::actingAs($subscriber);
        $this->get($download.'?context=management')->assertNotFound();
        $this->get('/api/reportes/fichas/bridge.pdf')->assertNotFound();
        Sanctum::actingAs($this->editor);
        $this->get($download.'?context=management')->assertOk();
        $this->editor->departamentos()->detach($this->department->id);
        $this->get('/api/reportes/fichas/bridge.pdf?context=management')->assertNotFound();
    }

    public function test_permanent_identity_is_unique_and_rehearsal_receipts_are_not_runtime_dependencies(): void
    {
        [, $p] = $this->convert();
        $origin = (array) DB::table('publication_origins')->first();
        $origin['id'] = (string) Str::uuid();
        $blocked = false;
        try { DB::transaction(fn () => DB::table('publication_origins')->insert($origin)); } catch (\Illuminate\Database\QueryException) { $blocked = true; }
        $this->assertTrue($blocked);
        // Runtime routing must not depend on the disposable rehearsal ledger.
        \Illuminate\Support\Facades\Schema::drop('phase2_publication_imports');
        $this->getJson('/api/publico/publicaciones')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $p->id);
        Sanctum::actingAs($this->editor);
        $this->patchJson('/api/departamentos/publicaciones/'.$p->id,
            ['titulo' => 'Updated without rehearsal tables', 'fecha_publicacion' => '2026-09-10'])->assertOk();
        $this->assertDatabaseCount('articulos', 1);
        $this->assertDatabaseCount('observatorio_publicaciones', 1);
        $migration = require database_path('migrations/2026_10_29_000002_create_publication_origins.php');
        $blocked = false;
        try { $migration->down(); } catch (\RuntimeException) { $blocked = true; }
        $this->assertTrue($blocked, 'The identity map must not be dropped while converted publications exist.');
    }

    public function test_category_deletion_keeps_the_identity_without_a_dangling_public_category(): void
    {
        $category = (string) Str::uuid();
        DB::table('categorias_dataset')->insert(['id' => $category, 'nombre' => 'Temporary category', 'codigo' => 'temporary-bridge']);
        [$old, $p] = $this->convert('articulos', ['categoria_id' => $category]);
        DB::table('categorias_dataset')->where('id', $category)->delete();
        $this->assertDatabaseHas('publication_origins', ['source_id' => $old->id, 'target_id' => $p->id, 'categoria_id' => null]);
        $this->getJson('/api/publico/publicaciones')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $p->id)->assertJsonPath('data.0.categoria_id', null)->assertJsonPath('data.0.categoria', null);
    }

    #[DataProvider('legacyTableStates')]
    public function test_current_and_legacy_pdf_urls_share_bytes_and_reader_headers(bool $withoutLegacyTables): void
    {
        [, $publication] = $this->convert('reportes');
        if ($withoutLegacyTables) {
            Schema::rename('articulos', 'rehearsal_articulos');
            Schema::rename('reportes', 'rehearsal_reportes');
        }
        $current = $this->get('/api/departamentos/publicaciones/'.$publication->id.'/download')->assertOk();
        $legacy = $this->get('/api/reportes/fichas/bridge.pdf')->assertOk();
        $current->assertStreamedContent("%PDF-1.4\nOriginal fixture\n%%EOF");
        $legacy->assertStreamedContent($current->streamedContent());
        foreach (['Content-Type', 'Cache-Control', 'Content-Disposition', 'X-Content-Type-Options'] as $header) {
            $this->assertNotNull($current->headers->get($header));
            $this->assertSame($current->headers->get($header), $legacy->headers->get($header));
        }
        $current->assertHeader('Content-Type', 'application/pdf')->assertHeaderMissing('Location');
        $this->assertStringContainsString('no-store', $current->headers->get('Cache-Control'));
    }

    public function test_unmapped_ficha_requires_its_original_report_even_if_the_file_still_exists(): void
    {
        $url = '/api/reportes/fichas/unmapped.pdf';
        $pdf = "%PDF-1.4\nUnmapped fixture\n%%EOF";
        ReporteModel::create(['nombre_indicador' => 'Unmapped report', 'departamento_id' => $this->department->id,
            'visibilidad' => 'publico', 'ficha_indicador' => $url]);
        Storage::disk('phase2-rehearsal')->put('public/fichas/unmapped.pdf', $pdf);
        $this->get($url)->assertOk()->assertContent($pdf);

        Schema::rename('reportes', 'rehearsal_reportes');

        $this->getJson($url)->assertNotFound()->assertExactJson(['message' => 'Ficha no encontrada']);
        Storage::disk('phase2-rehearsal')->assertExists('public/fichas/unmapped.pdf');
    }

    public function test_ambiguous_ficha_is_denied_with_legacy_references_and_with_origins_only(): void
    {
        [$original, $publication] = $this->convert('reportes');
        $url = '/api/reportes/fichas/bridge.pdf';
        $privateReport = ReporteModel::create(['nombre_indicador' => 'Restricted reference',
            'ficha_indicador' => $url, 'visibilidad' => 'privado']);
        $this->getJson($url)->assertNotFound();
        $privateReport->delete();
        $this->getJson($url)->assertNotFound();

        $duplicateTarget = $publication->replicate();
        $duplicateTarget->codigo = 'REP-MIG-DUPLICATE';
        $duplicateTarget->saveOrFail();
        $origin = (array) DB::table('publication_origins')->where('source_id', $original->id)->first();
        DB::table('publication_origins')->insert([...$origin, 'id' => (string) Str::uuid(),
            'source_id' => $privateReport->id, 'target_id' => $duplicateTarget->id]);
        Schema::rename('reportes', 'rehearsal_reportes');

        $this->getJson($url)->assertNotFound();
    }

    public function test_revoked_editor_cannot_open_the_stored_pdf_through_either_adapter(): void
    {
        [, $publication] = $this->convert('reportes');
        $publication->update(['estado' => 'EN_REVISION']);
        $this->editor->departamentos()->detach($this->department->id);
        Sanctum::actingAs($this->editor);
        $this->mock(\App\Infrastructure\Services\PublicationPdfStorage::class)->shouldNotReceive('readStream');
        foreach (['/api/departamentos/publicaciones/'.$publication->id.'/download', '/api/reportes/fichas/bridge.pdf'] as $url) {
            $this->getJson($url.'?context=management')->assertNotFound()->assertHeaderMissing('Location');
        }
    }

    public function test_missing_imported_copy_never_falls_back_to_the_original_file_or_sharepoint(): void
    {
        [, $publication] = $this->convert('reportes');
        $publication->update(['archivo_pdf' => null, 'sharepoint_url' => 'https://tenant.sharepoint.com/original.pdf']);
        $this->mock(\App\Infrastructure\Services\PublicationPdfStorage::class)->shouldNotReceive('readStream');
        foreach (['/api/departamentos/publicaciones/'.$publication->id.'/download', '/api/reportes/fichas/bridge.pdf'] as $url) {
            $this->getJson($url)->assertStatus(409)->assertHeaderMissing('Location');
        }
        Storage::disk('phase2-rehearsal')->assertExists('public/fichas/bridge.pdf');
    }

    public function test_storage_outage_is_preserved_by_both_pdf_adapters(): void
    {
        [, $publication] = $this->convert('reportes');
        $this->mock(\App\Infrastructure\Services\PublicationPdfStorage::class)
            ->shouldReceive('readStream')->twice()->with($publication->archivo_pdf)
            ->andThrow(new \Symfony\Component\HttpKernel\Exception\HttpException(503, 'Synthetic storage outage.'));
        foreach (['/api/departamentos/publicaciones/'.$publication->id.'/download', '/api/reportes/fichas/bridge.pdf'] as $url) {
            $this->getJson($url)->assertStatus(503)->assertHeaderMissing('Location');
        }
        Storage::disk('phase2-rehearsal')->assertExists('public/fichas/bridge.pdf');
    }
}
