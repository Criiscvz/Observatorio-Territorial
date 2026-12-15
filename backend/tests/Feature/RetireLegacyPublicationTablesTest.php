<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\LegacyPublicationTables;
use Tests\TestCase;

final class RetireLegacyPublicationTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_schema_and_previously_retired_databases_have_no_legacy_tables(): void
    {
        $this->assertFalse(Schema::hasTable('articulos'));
        $this->assertFalse(Schema::hasTable('reportes'));
        $this->assertTrue(Schema::hasTable('observatorio_publicaciones'));

        LegacyPublicationTables::retirement()->up();

        $this->assertFalse(Schema::hasTable('articulos'));
        $this->assertFalse(Schema::hasTable('reportes'));
        $this->assertTrue(Schema::hasTable('publication_origins'));
    }

    public function test_empty_legacy_tables_can_be_retired_after_rollback(): void
    {
        $migration = LegacyPublicationTables::retirement();
        $migration->down();

        $this->assertTrue(Schema::hasColumns('articulos', ['departamento_id', 'estado', 'enlace', 'visibilidad']));
        $this->assertTrue(Schema::hasColumns('reportes', ['departamento_id', 'ficha_indicador', 'visibilidad']));

        $migration->up();

        $this->assertFalse(Schema::hasTable('articulos'));
        $this->assertFalse(Schema::hasTable('reportes'));
    }

    public function test_missing_sources_and_separate_archive_tables_are_handled_independently(): void
    {
        $migration = LegacyPublicationTables::retirement();
        $migration->down();
        Schema::rename('reportes', 'reportes_nc04_resguardo');
        $id = (string) Str::uuid();
        DB::table('reportes_nc04_resguardo')->insert(['id' => $id, 'nombre_indicador' => 'Archived fixture']);

        $migration->up();

        $this->assertFalse(Schema::hasTable('articulos'));
        $this->assertFalse(Schema::hasTable('reportes'));
        $this->assertDatabaseHas('reportes_nc04_resguardo', ['id' => $id]);
    }

    public function test_legacy_rows_including_soft_deleted_rows_block_both_drops(): void
    {
        $migration = LegacyPublicationTables::retirement();
        $migration->down();
        $id = (string) Str::uuid();
        DB::table('reportes')->insert([
            'id' => $id,
            'nombre_indicador' => 'Archived legacy report',
            'deleted_at' => now(),
        ]);

        try {
            $migration->up();
            $this->fail('The retirement must stop when a legacy table contains rows.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('reportes contains legacy records', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('articulos'));
        $this->assertDatabaseHas('reportes', ['id' => $id]);
    }

    public function test_a_dependent_foreign_key_blocks_the_entire_retirement(): void
    {
        $migration = LegacyPublicationTables::retirement();
        $migration->down();
        Schema::create('legacy_report_references', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('report_id')->constrained('reportes')->cascadeOnDelete();
        });

        try {
            $migration->up();
            $this->fail('The retirement must preserve tables with external dependencies.');
        } catch (QueryException $exception) {
            $this->assertSame('2BP01', $exception->errorInfo[0]);
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('foreign key still references', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('articulos'));
        $this->assertTrue(Schema::hasTable('reportes'));
        $this->assertTrue(Schema::hasTable('legacy_report_references'));
    }
}
