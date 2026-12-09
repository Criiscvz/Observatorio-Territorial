<?php

namespace Tests\Feature;

use App\Models\BarometroPublicacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BarometroLibraryTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/admin/barometro';

    private const PUBLIC = '/api/publico/barometro';

    public function test_admin_publishes_in_one_library_and_archiving_removes_the_report_from_public_view(): void
    {
        Sanctum::actingAs(User::factory()->create(['rol' => 'ADMIN']));
        $path = self::ADMIN.'/investigacion/publicaciones';
        $public = self::PUBLIC.'/investigacion/publicaciones';
        $id = $this->postJson($path, $this->publication())->assertCreated()->json('data.id');

        $this->getJson(self::ADMIN.'/secciones')->assertOk()->assertJsonPath('data.investigacion', 1);
        $this->getJson($path.'?estado=EN_REVISION')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($public)->assertOk()->assertJsonCount(0, 'data');

        $published = $this->publication(['estado' => 'PUBLICACION']);
        $this->patchJson(self::ADMIN.'/vinculacion/publicaciones/'.$id, $published)->assertNotFound();
        $this->patchJson($path.'/'.$id, $published)->assertOk()->assertJsonPath('data.estado', 'PUBLICACION');
        $this->getJson($public.'?q=ULEAM')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.per_page', 20);
        $this->getJson($public.'?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::PUBLIC.'/vinculacion/publicaciones')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::PUBLIC.'/barometro/publicaciones')->assertOk()->assertJsonCount(0, 'data');

        $this->patchJson($path.'/'.$id, $this->publication(['estado' => 'ARCHIVADO']))->assertOk();
        $this->getJson($public.'?estado=ARCHIVADO')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_all_administrative_routes_require_an_active_global_admin(): void
    {
        $path = self::ADMIN.'/barometro/publicaciones';
        $publication = $this->createPublication('barometro', 'EN_REVISION');
        $operations = [
            ['GET', self::ADMIN.'/secciones', []],
            ['GET', $path, []],
            ['POST', $path, $this->publication()],
            ['PATCH', $path.'/'.$publication->id, $this->publication(['estado' => 'PUBLICACION'])],
        ];

        foreach ($operations as [$method, $url, $body]) {
            $this->json($method, $url, $body)->assertUnauthorized();
        }

        foreach (['ADMIN_OBSERVATORIO', 'EDITOR', 'USER', 'SUBSCRIBER'] as $role) {
            Sanctum::actingAs(User::factory()->create(['rol' => $role]));
            foreach ($operations as [$method, $url, $body]) {
                $this->json($method, $url, $body)->assertForbidden();
            }
        }

        Sanctum::actingAs(User::factory()->create(['rol' => 'ADMIN', 'is_active' => false]));
        foreach ($operations as [$method, $url, $body]) {
            $this->json($method, $url, $body)->assertUnauthorized();
        }

        $this->assertDatabaseCount('barometro_publicaciones', 1);
        $this->assertDatabaseHas('barometro_publicaciones', ['id' => $publication->id, 'estado' => 'EN_REVISION']);
    }

    public function test_guests_only_see_published_reports_in_the_requested_section(): void
    {
        $published = $this->createPublication('investigacion', 'PUBLICACION');
        $this->createPublication('investigacion', 'EN_REVISION');
        $this->createPublication('investigacion', 'ARCHIVADO');
        $this->createPublication('vinculacion', 'PUBLICACION');
        $path = self::PUBLIC.'/investigacion/publicaciones';

        $this->getJson($path.'?estado=ARCHIVADO')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $published->id);
        $this->getJson($path.'?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');

        Sanctum::actingAs(User::factory()->create(['rol' => 'ADMIN']));
        $this->getJson(self::ADMIN.'/investigacion/publicaciones?estado=ARCHIVADO')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.estado', 'ARCHIVADO');
        $this->getJson(self::ADMIN.'/investigacion/publicaciones?estado=DESCONOCIDO')
            ->assertUnprocessable()->assertJsonValidationErrors('estado');
    }

    public function test_only_public_power_bi_links_are_accepted(): void
    {
        $path = self::ADMIN.'/barometro/publicaciones';
        Sanctum::actingAs(User::factory()->create(['rol' => 'ADMIN']));
        foreach (['https://example.test/view?r=x', 'https://app.powerbi.com.example.test/view?r=x',
            'https://app.powerbi.com/reportEmbed?reportId=x', 'https://app.powerbi.com/view?r=&r=x'] as $link) {
            $this->postJson($path, $this->publication(['link_url' => $link]))
                ->assertUnprocessable()->assertJsonValidationErrors('link_url');
        }
        $this->postJson($path, $this->publication(['archivo' => 'documento.pdf']))
            ->assertUnprocessable()->assertJsonValidationErrors('archivo');
        $this->postJson(self::ADMIN.'/otra/publicaciones', $this->publication())->assertNotFound();
        $this->assertDatabaseCount('barometro_publicaciones', 0);
    }

    private function createPublication(string $section, string $state): BarometroPublicacion
    {
        $publication = new BarometroPublicacion($this->publication(['estado' => $state]));
        $publication->seccion = $section;
        $publication->save();

        return $publication;
    }

    private function publication(array $fields = []): array
    {
        return array_replace([
            'titulo' => 'Resultados de investigación', 'fuente' => 'ULEAM', 'descripcion' => 'Resultados del periodo.',
            'fecha_publicacion' => '2026-11-23', 'link_url' => 'https://app.powerbi.com/view?r=reporte-publico',
            'estado' => 'EN_REVISION',
        ], $fields);
    }
}
