<?php

namespace Tests\Feature;

use App\Application\Publicaciones\PublicPublicationCatalog;
use App\Application\Publicaciones\RehearsalPublicationCatalog;
use App\Infrastructure\Persistence\Eloquent\Models\ArticuloModel;
use App\Infrastructure\Persistence\Eloquent\Models\ReporteModel;
use App\Models\Departamento;
use App\Models\ObservatorioPublicacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\LegacyPublicationTables;
use Tests\TestCase;

class PublicPublicationCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function department(bool $public = true): Departamento
    {
        return Departamento::create(['nombre' => 'Salud', 'codigo_interno' => uniqid('CAT-'), 'publico' => $public]);
    }

    private function publication(Departamento $d, array $extra = []): ObservatorioPublicacion
    {
        return ObservatorioPublicacion::create([...[
            'departamento_id' => $d->id, 'creado_por' => User::factory()->create()->id,
            'tipo' => 'ARTICULO', 'codigo' => uniqid('ART-'), 'titulo' => 'Investigación pública',
            'fecha_publicacion' => '2026-10-20', 'estado' => 'PUBLICACION', 'autores' => ['Ana Pérez'],
            'fuente' => 'ULEAM', 'archivo_pdf' => 'test.pdf', 'nombre_archivo_original' => 'test.pdf',
        ], ...$extra]);
    }

    public function test_unified_publications_are_paginated_in_sql_and_ties_are_stable(): void
    {
        $d = $this->department();
        for ($i = 0; $i < 22; $i++) {
            $this->publication($d, ['titulo' => 'Artículo '.$i, 'created_at' => '2026-10-01 12:00:00']);
        }
        $this->publication($d, ['tipo' => 'REPORTE']);
        $this->publication($d, ['tipo' => 'LIBRO']);
        DB::enableQueryLog();
        $url = '/api/publico/publicaciones?departamento_id='.$d->id;
        $first = $this->getJson($url)->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 24)
            ->assertJsonPath('meta.per_page', 20)->assertJsonPath('counts.ARTICULO', 22)
            ->assertJsonPath('counts.REPORTE', 1)->assertJsonPath('counts.LIBRO', 1)->json('data');
        $sql = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $this->assertTrue((bool) array_filter($sql, fn ($q) => str_contains(strtolower($q), 'observatorio_publicaciones') && str_contains(strtolower($q), 'limit 20')));
        $second = $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(4, 'data')->json('data');
        $keys = array_column([...$first, ...$second], 'resource_key');
        $this->assertCount(24, array_unique($keys));
        $this->assertSame(array_column($first, 'resource_key'), array_column($this->getJson($url)->json('data'), 'resource_key'));
        $this->getJson($url.'&tipo=LIBRO')->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
    }

    public function test_visibility_is_applied_before_calculating_public_totals(): void
    {
        LegacyPublicationTables::retirement()->down();
        $public = $this->department(); $private = $this->department(false); $deleted = $this->department(); $deleted->delete();
        $this->publication($public);
        foreach ([$private, $deleted] as $d) {
            $this->publication($d);
            ArticuloModel::create(['departamento_id' => $d->id, 'titulo' => 'Oculto', 'estado' => 'PUBLICADO']);
            ReporteModel::create(['departamento_id' => $d->id, 'nombre_indicador' => 'Oculto']);
        }
        foreach (['EN_REVISION', 'SUSPENDIDO', 'ARCHIVADO', 'RECHAZADO'] as $state) {
            $this->publication($public, ['estado' => $state, 'observacion_revision' => 'Motivo interno']);
        }
        $this->getJson('/api/publico/publicaciones')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)->assertJsonPath('counts.ARTICULO', 1)->assertJsonPath('counts.REPORTE', 0);
        $this->getJson('/api/publico/publicaciones?departamento_id='.$private->id)->assertNotFound();
    }

    public function test_catalog_statistics_management_and_pdfs_work_by_default_without_legacy_tables(): void
    {
        LegacyPublicationTables::retirement()->down();
        config(['filesystems.default' => 'local']);
        Storage::fake('local');
        $publicPdf = "%PDF-1.4\nPublic fixture\n%%EOF";
        $privatePdf = "%PDF-1.4\nPrivate fixture\n%%EOF";
        Storage::disk('local')->put('test.pdf', $publicPdf);
        Storage::disk('local')->put('draft.pdf', $privatePdf);

        $department = $this->department();
        $article = $this->publication($department);
        $this->publication($department, ['tipo' => 'REPORTE']);
        $draft = $this->publication($department, ['estado' => 'EN_REVISION', 'archivo_pdf' => 'draft.pdf', 'nombre_archivo_original' => 'draft.pdf']);
        $this->publication($this->department(false), ['tipo' => 'LIBRO']);
        ArticuloModel::create(['departamento_id' => $department->id, 'titulo' => 'Pendiente de conciliar', 'estado' => 'PUBLICADO']);
        ReporteModel::create(['departamento_id' => $department->id, 'nombre_indicador' => 'Reporte pendiente de conciliar']);

        $catalog = '/api/publico/publicaciones?departamento_id='.$department->id;
        $stats = '/api/publico/estadisticas';
        $management = '/api/departamentos/'.$department->id.'/biblioteca/publicaciones';
        $publicDownload = '/api/departamentos/publicaciones/'.$article->id.'/download';
        $privateDownload = '/api/departamentos/publicaciones/'.$draft->id.'/download?context=management';
        $catalogBefore = $this->getJson($catalog)->assertOk()->assertJsonPath('meta.total', 2)->json();
        $statsBefore = $this->getJson($stats)->assertOk()->assertJsonPath('articulos', 1)
            ->assertJsonPath('reportes', 1)->assertJsonPath('libros', 0)->json();

        Schema::rename('articulos', 'rehearsal_articulos');
        Schema::rename('reportes', 'rehearsal_reportes');
        try {
            $this->getJson($catalog)->assertOk()->assertExactJson($catalogBefore);
            $this->getJson($stats)->assertOk()->assertExactJson($statsBefore);
            $this->getJson($catalog.'&tipo=ARTICULO&q=PEREZ')->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $article->id)->assertJsonPath('counts.ARTICULO', 1)
                ->assertJsonPath('counts.REPORTE', 1)->assertJsonPath('counts.LIBRO', 0);
            $this->get($publicDownload)->assertOk()->assertStreamedContent($publicPdf);
            $this->getJson($management)->assertUnauthorized();
            $this->getJson($privateDownload)->assertNotFound();

            Sanctum::actingAs(User::factory()->create(['rol' => 'ADMIN']));
            $this->getJson($management.'?tipo=ARTICULO')->assertOk()
                ->assertJsonPath('meta.total', 2)->assertJsonPath('counts.REPORTE', 1);
            $this->getJson($management.'/'.$draft->id)->assertOk()
                ->assertJsonPath('data.id', $draft->id)->assertJsonPath('data.estado', 'EN_REVISION');
            $this->get($privateDownload)->assertOk()->assertStreamedContent($privatePdf);
        } finally {
            Schema::rename('rehearsal_reportes', 'reportes');
            Schema::rename('rehearsal_articulos', 'articulos');
        }
    }

    public function test_explicit_contract_redacts_private_fields_and_editor_is_not_a_subscriber(): void
    {
        $d = $this->department();
        $p = $this->publication($d, ['solo_suscriptores' => true, 'link_url' => 'https://example.test/private',
            'sharepoint_url' => 'https://tenant.sharepoint.com/private.pdf', 'sharepoint_file_id' => 'private-id']);
        foreach ([null, 'EDITOR', 'ADMIN_OBSERVATORIO', 'SUBSCRIBER', 'ADMIN'] as $role) {
            \Illuminate\Support\Facades\Auth::forgetGuards();
            if ($role) { Sanctum::actingAs(User::factory()->create(['rol' => $role])); }
            $unlocked = in_array($role, ['ADMIN', 'SUBSCRIBER'], true);
            $row = $this->getJson('/api/publico/publicaciones')->assertOk()->assertJsonPath('data.0.bloqueado', ! $unlocked)->json('data.0');
            $this->assertSame($unlocked ? "/api/departamentos/publicaciones/{$p->id}/download" : null, $row['download_url']);
            foreach (['archivo_pdf', 'creado_por', 'creador', 'observacion_revision', 'sharepoint_file_id', 'sharepoint_error'] as $key) {
                $this->assertArrayNotHasKey($key, $row);
            }
        }
    }

    public function test_search_is_bound_literal_accent_insensitive_and_counts_keep_tab_totals(): void
    {
        $d = $this->department(); $p = $this->publication($d);
        $this->publication($d, ['titulo' => 'Otra', 'autores' => ['Luis'], 'fuente' => 'Ministerio']);
        foreach (['PEREZ', 'investigacion', $p->codigo] as $q) {
            $this->getJson('/api/publico/publicaciones?q='.rawurlencode($q))->assertJsonPath('meta.total', 1)
                ->assertJsonPath('counts.ARTICULO', 2)->assertJsonPath('data.0.id', $p->id);
        }
        foreach (['%', '_', "' OR 1=1 --"] as $q) {
            $this->getJson('/api/publico/publicaciones?q='.rawurlencode($q))->assertJsonPath('meta.total', 0);
        }
        foreach (['tipo=ATLAS', 'page=0', 'per_page=100', 'departamento_id=invalid', 'q[]=bad'] as $query) {
            $this->getJson('/api/publico/publicaciones?'.$query)->assertUnprocessable();
        }
    }

    public function test_inventory_reports_legacy_blockers_without_changing_any_record(): void
    {
        LegacyPublicationTables::retirement()->down();
        $article = ArticuloModel::create(['titulo' => 'Conservar íntegro', 'estado' => 'BORRADOR', 'visibilidad' => 'privado']);
        $before = $article->fresh()->getAttributes();
        $this->assertSame(0, Artisan::call('publications:inventory', ['--json' => true]));
        $result = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $result['legacy_owner_decisions_required']);
        $this->assertSame(0, $result['legacy']['reportes']['total']);
        $this->assertTrue($result['source_tables_retained']);
        $this->assertFalse($result['automatic_migration_enabled']);
        $this->assertSame($before, $article->fresh()->getAttributes());
        $this->assertDatabaseCount('articulos', 1);
        $this->assertDatabaseCount('observatorio_publicaciones', 0);
    }

    public function test_inventory_distinguishes_unavailable_sources_and_keeps_unified_totals(): void
    {
        LegacyPublicationTables::retirement()->down();
        $publication = $this->publication($this->department());
        $before = $publication->fresh()->getAttributes();
        ArticuloModel::create(['titulo' => 'Synthetic source retained', 'estado' => 'BORRADOR']);
        Schema::rename('reportes', 'rehearsal_reportes');

        $this->assertSame(0, Artisan::call('publications:inventory', ['--json' => true]));
        $result = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertNull($result['legacy']['reportes']);
        $this->assertSame(1, $result['legacy']['articulos']['active']);
        $this->assertNull($result['legacy_owner_decisions_required']);
        $this->assertFalse($result['source_tables_retained']);

        Schema::rename('articulos', 'rehearsal_articulos');
        $this->assertSame(0, Artisan::call('publications:inventory', ['--json' => true]));
        $result = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['articulos' => null, 'reportes' => null], $result['legacy']);
        $this->assertSame(1, $result['target_total']);
        $this->assertSame(['ARTICULO' => 1], $result['target_by_type']);
        $this->artisan('publications:inventory')->expectsOutputToContain('Unavailable')->assertSuccessful();
        $this->assertSame($before, $publication->fresh()->getAttributes());
        $this->assertDatabaseCount('rehearsal_articulos', 1);
    }

    public function test_rehearsal_category_filter_and_source_keys_preserve_colliding_ids(): void
    {
        LegacyPublicationTables::retirement()->down();
        $d = $this->department();
        $category = \Illuminate\Support\Str::uuid()->toString();
        DB::table('categorias_dataset')->insert(['id' => $category, 'nombre' => 'Investigación', 'codigo' => 'investigacion']);
        $p = $this->publication($d);
        $legacy = ArticuloModel::create(['departamento_id' => $d->id, 'categoria_id' => $category, 'titulo' => 'Otro origen', 'estado' => 'PUBLICADO']);
        $legacy->update(['id' => $p->id]);
        config(['publications.legacy_rehearsal_enabled' => true, 'filesystems.default' => 'phase2-rehearsal']);
        $this->app->bind(PublicPublicationCatalog::class, RehearsalPublicationCatalog::class);
        $this->getJson('/api/publico/publicaciones?departamento_id='.$d->id)->assertJsonPath('meta.total', 2);
        $this->getJson('/api/publico/publicaciones?categoria_id='.$category)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.origen', 'articulos')->assertJsonPath('data.0.categoria.nombre', 'Investigación')
            ->assertJsonPath('data.0.titulo', 'Otro origen');
        $this->getJson('/api/publico/estadisticas')->assertJsonPath('articulos', 2);
    }
}
