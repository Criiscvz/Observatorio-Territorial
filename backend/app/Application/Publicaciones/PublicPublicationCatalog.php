<?php

declare(strict_types=1);

namespace App\Application\Publicaciones;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** SQL read model for the public library and its totals. */
class PublicPublicationCatalog
{
    public const TYPES = ['ARTICULO', 'REPORTE', 'LIBRO'];

    public function query(array $filters = []): Builder
    {
        $query = DB::query()->fromSub($this->publications(), 'catalog');
        foreach (['tipo', 'departamento_id', 'categoria_id'] as $key) {
            if (filled($filters[$key] ?? null)) {
                $query->where($key, $filters[$key]);
            }
        }
        if (filled($filters['q'] ?? null)) {
            // Translate accents consistently without requiring a PostgreSQL extension.
            $search = '%'.$this->normalize((string) $filters['q']).'%';
            $query->where(function (Builder $q) use ($search): void {
                foreach (['titulo', 'codigo', 'autores', 'fuente'] as $column) {
                    $q->orWhereRaw($this->normalizedSql($column).' LIKE ? ESCAPE \'!\'', [$search]);
                }
            });
        }
        return $query;
    }

    public function ordered(array $filters = []): Builder
    {
        return $this->query($filters)->orderByRaw('fecha_publicacion DESC NULLS LAST')
            ->orderByDesc('created_at')->orderBy('origen')->orderBy('id');
    }

    protected function publications(): Builder
    {
        return DB::table('observatorio_publicaciones as p')
            ->leftJoin('publication_origins as m', 'm.target_id', '=', 'p.id')
            ->leftJoin('categorias_dataset as c', 'c.id', '=', 'm.categoria_id')
            ->join('departamentos as d', 'd.id', '=', 'p.departamento_id')
            ->whereNull('d.deleted_at')->where('d.publico', true)
            ->whereNull('p.eliminado_legado_at')
            ->where(fn (Builder $q) => $q->whereNull('p.visibilidad_legada')->orWhereIn('p.visibilidad_legada', ['publico', 'suscriptor']))
            ->where('p.estado', 'PUBLICACION')->whereIn('p.tipo', self::TYPES)
            ->selectRaw("CAST(p.id AS TEXT) id, 'publicaciones' origen, p.tipo, p.codigo, p.titulo, p.descripcion,
                CAST(p.autores AS TEXT) autores, p.fuente, p.fecha_publicacion, p.created_at, p.updated_at,
                CAST(p.departamento_id AS TEXT) departamento_id, d.nombre departamento_nombre,
                CAST(m.categoria_id AS TEXT) categoria_id, c.nombre categoria_nombre,
                c.codigo categoria_codigo, c.color categoria_color, c.icono categoria_icono,
                p.solo_suscriptores, p.link_url, p.archivo_pdf,
                p.sharepoint_url, p.sharepoint_file_type, p.sharepoint_file_id,
                CAST(NULL AS TEXT) ficha_indicador, CAST(m.fecha_recepcion AS TEXT) fecha_recepcion");
    }

    private function normalize(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(strtr(trim($value),
            array_combine(mb_str_split('ÁÉÍÓÚÜÑáéíóúüñ'), mb_str_split('AEIOUUNaeiouun')))));
    }

    private function normalizedSql(string $column): string
    {
        $sql = 'COALESCE('.$column.", '')";
        foreach (array_combine(mb_str_split('ÁÉÍÓÚÜÑáéíóúüñ'), mb_str_split('AEIOUUNaeiouun')) as $from => $to) {
            $sql = "REPLACE({$sql}, '{$from}', '{$to}')";
        }
        return 'LOWER('.$sql.')';
    }
}
