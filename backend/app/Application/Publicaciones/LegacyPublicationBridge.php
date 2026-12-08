<?php

declare(strict_types=1);

namespace App\Application\Publicaciones;

use App\Models\ObservatorioPublicacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Resolves previously issued report sheet links to their current PDFs. */
final class LegacyPublicationBridge
{
    public function __construct(private readonly ReadPublicationPdf $readPdf) {}

    private function resolveReport(string $id): ?ObservatorioPublicacion
    {
        $origin = null;
        if (Schema::hasTable('publication_origins')) {
            $origin = DB::table('publication_origins')->where('source_table', 'reportes')->where('source_id', $id)->first();
        }
        if (! Schema::hasTable('observatorio_publicaciones')) { abort_if($origin !== null, 404); return null; }
        $native = ObservatorioPublicacion::withoutGlobalScopes()->whereKey($id)->where('tipo', 'REPORTE')->first();
        // Never guess between two different resources sharing a URL identity.
        if ($origin && $native && $origin->target_id !== $native->id) { abort(409, 'Identidad ambigua; utiliza la biblioteca de publicaciones.'); }
        if ($origin?->source_kind === 'compatibility' && DB::table('reportes')->where('id', $id)->exists()) {
            abort(409, 'Identidad ambigua; utiliza la biblioteca de publicaciones.');
        }
        if (! $origin && $native && DB::table('reportes')->where('id', $id)->exists()) {
            abort(409, 'Identidad ambigua; utiliza la biblioteca de publicaciones.');
        }
        if (! $origin && ! $native) { return null; }
        $publication = ObservatorioPublicacion::query()->whereKey($origin?->target_id ?? $id)->where('tipo', 'REPORTE')->first();
        abort_unless($publication, 404);

        return $publication;
    }

    private function authorizeRead(Request $request, ObservatorioPublicacion $p): void
    {
        $user = $request->user('sanctum') ?: $request->user();
        $management = $request->query('context') === 'management' && $user?->canReadPublicationForManagement($p);
        if ($management) { return; }
        abort_unless($p->departamento?->publico && $p->estado === 'PUBLICACION' && ! $p->hasPrivateLegacyAccess(), 404);
        abort_if($p->solo_suscriptores && ! ($user?->isAdmin() || $user?->isSubscriber()), 403);
    }

    public function file(Request $request, string $filename): ?PublicationPdf
    {
        if (! Schema::hasTable('publication_origins')) { return null; }
        $maps = DB::table('publication_origins')->where('source_table', 'reportes')->where('legacy_file_name', $filename)->get();
        if ($maps->isEmpty()) { return null; }
        // Ambiguous/shared identities are never resolved by picking the first row.
        abort_unless($maps->count() === 1, 404);
        $map = $maps->first();
        $otherReferences = DB::table('reportes')->where('id', '!=', $map->source_id)
            ->where('ficha_indicador', 'like', '%'.$filename)->get(['ficha_indicador']);
        abort_if($otherReferences->contains(fn ($row) => basename(parse_url((string) $row->ficha_indicador, PHP_URL_PATH) ?: '') === $filename), 404);
        $publication = $this->resolveReport($map->source_id);
        abort_unless($publication, 404);
        $this->authorizeRead($request, $publication);
        return $this->readPdf->execute($request->user('sanctum') ?: $request->user(),
            $publication, $request->query('context') === 'management');
    }
}
