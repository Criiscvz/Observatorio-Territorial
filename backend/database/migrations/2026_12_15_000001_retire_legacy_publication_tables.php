<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = ['articulos', 'reportes'];

    public function up(): void
    {
        $connection = DB::connection($this->getConnection());
        $schema = $connection->getSchemaBuilder();

        $connection->transaction(function () use ($connection, $schema): void {
            $tables = array_values(array_filter(self::TABLES, $schema->hasTable(...)));
            if ($tables === []) {
                return;
            }

            $driver = $connection->getDriverName();
            if ($driver === 'pgsql') {
                $wrapped = array_map($connection->getQueryGrammar()->wrapTable(...), $tables);
                $connection->statement('LOCK TABLE '.implode(', ', $wrapped).' IN ACCESS EXCLUSIVE MODE NOWAIT');
                $connection->statement('SET LOCAL row_security = off');
            } elseif ($driver !== 'sqlite') {
                throw new RuntimeException('NC-04 requires PostgreSQL or SQLite to retire legacy publication tables safely.');
            }

            foreach ($tables as $table) {
                if ($connection->table($table)->exists()) {
                    throw new RuntimeException("NC-04: {$table} contains legacy records. Reconcile and back them up before retrying.");
                }
            }

            // SQLite can leave a dangling foreign key when an empty parent table is dropped.
            if ($driver === 'sqlite') {
                $names = array_map(fn (string $table): string => $connection->getTablePrefix().$table, $tables);
                $parameters = implode(', ', array_fill(0, count($names), '?'));
                $dependency = $connection->selectOne(
                    'SELECT s.name FROM sqlite_schema AS s JOIN pragma_foreign_key_list(s.name) AS fk '
                    ."ON s.type = 'table' WHERE fk.\"table\" IN ({$parameters}) LIMIT 1",
                    $names,
                );
                if ($dependency !== null) {
                    throw new RuntimeException('NC-04: a foreign key still references a legacy publication table.');
                }
            }

            // PostgreSQL's DROP TABLE defaults to RESTRICT and the transaction covers both tables.
            foreach ($tables as $table) {
                $schema->drop($table);
            }
        });
    }

    public function down(): void
    {
        $connection = DB::connection($this->getConnection());
        $schema = $connection->getSchemaBuilder();

        $connection->transaction(function () use ($schema): void {
            if (! $schema->hasTable('articulos')) {
                (require __DIR__.'/2026_07_02_000001_create_articulos_table.php')->up();
                $schema->table('articulos', function (Blueprint $table): void {
                    $table->text('estado')->nullable()->after('fuente');
                    $table->text('enlace')->nullable()->after('estado');
                    $table->foreignUuid('departamento_id')->nullable()->after('categoria_id')
                        ->constrained('departamentos')->nullOnDelete();
                    $table->string('visibilidad')->default('publico')->after('enlace');
                });
            }

            if (! $schema->hasTable('reportes')) {
                (require __DIR__.'/2026_07_02_000002_create_reportes_table.php')->up();
                $schema->table('reportes', function (Blueprint $table): void {
                    $table->foreignUuid('departamento_id')->nullable()->after('categoria_id')
                        ->constrained('departamentos')->nullOnDelete();
                    $table->string('visibilidad')->default('publico')->after('ficha_indicador');
                });
            }
        });
    }
};
