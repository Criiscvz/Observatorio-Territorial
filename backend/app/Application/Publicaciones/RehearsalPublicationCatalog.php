<?php

declare(strict_types=1);

namespace App\Application\Publicaciones;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Compares all sources during a guarded migration or recovery rehearsal. */
class RehearsalPublicationCatalog extends PublicPublicationCatalog
{
    public function query(array $filters = []): Builder
    {
        $rehearsal = app(LegacyPublicationRehearsal::class);
        $rehearsal->assertDisposable();
        if (! $rehearsal->sourceTablesRetained()) {
            throw new LegacyRehearsalBlocked('Restore both legacy source tables before comparing the complete catalog.');
        }
        return parent::query($filters);
    }

    protected function publications(): Builder
    {
        return parent::publications()
            ->unionAll($this->legacy('articulos'))
            ->unionAll($this->legacy('reportes'));
    }

    private function legacy(string $table): Builder
    {
        $article = $table === 'articulos';
        $query = DB::table($table.' as p')->leftJoin('departamentos as d', 'd.id', '=', 'p.departamento_id')
            ->whereNotExists(fn (Builder $map) => $map->selectRaw('1')->from('publication_origins as m')
                ->where('m.source_kind', 'legacy')->where('m.source_table', $table)->whereColumn('m.source_id', 'p.id'))
            ->leftJoin('categorias_dataset as c', 'c.id', '=', 'p.categoria_id')
            ->whereNull('p.deleted_at')
            ->where(fn (Builder $q) => $q->whereNull('p.visibilidad')->orWhereIn('p.visibilidad', ['publico', 'suscriptor']))
            ->where(fn (Builder $q) => $q->whereNull('p.departamento_id')->orWhere(fn (Builder $d) =>
                $d->whereNotNull('d.id')->whereNull('d.deleted_at')->where('d.publico', true)));
        if ($article) {
            $query->where(fn (Builder $q) => $q->whereNull('p.estado')->orWhereIn('p.estado', ['PUBLICADO', 'PUBLICACION']));
        }
        // These expressions are fixed internal identifiers, never request input.
        $title = $article ? 'p.titulo' : 'p.nombre_indicador';
        $description = $article ? 'p.descripcion' : 'p.descripcion_indicador';
        $authors = $article ? 'p.autor' : 'CAST(NULL AS TEXT)';
        $link = $article ? 'p.enlace' : 'p.link_url';
        $file = $article ? 'CAST(NULL AS TEXT)' : 'p.ficha_indicador';
        $received = $article ? 'CAST(p.fecha_recepcion AS TEXT)' : 'CAST(NULL AS TEXT)';
        return $query->selectRaw("CAST(p.id AS TEXT) id, ? origen, ? tipo, CAST(NULL AS TEXT) codigo,
            {$title} titulo, {$description} descripcion, {$authors} autores, p.fuente,
            p.fecha_publicacion, p.created_at, p.updated_at, CAST(p.departamento_id AS TEXT) departamento_id,
            d.nombre departamento_nombre, CAST(p.categoria_id AS TEXT) categoria_id,
            c.nombre categoria_nombre, c.codigo categoria_codigo, c.color categoria_color, c.icono categoria_icono,
            CASE WHEN p.visibilidad = 'suscriptor' THEN true ELSE false END solo_suscriptores,
            {$link} link_url, CAST(NULL AS TEXT) archivo_pdf, CAST(NULL AS TEXT) sharepoint_url,
            CAST(NULL AS TEXT) sharepoint_file_type, CAST(NULL AS TEXT) sharepoint_file_id,
            {$file} ficha_indicador, {$received} fecha_recepcion", [$table, $article ? 'ARTICULO' : 'REPORTE']);
    }
}
