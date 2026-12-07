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
        $hasLegacyReports = Schema::hasTable('reportes');
        if ($hasLegacyReports) {
            $otherReferences = DB::table('reportes')->where('id', '!=', $map->source_id)
                ->where('ficha_indicador', 'like', '%'.$filename)->get(['ficha_indicador']);
            abort_if($otherReferences->contains(fn ($row) => basename(parse_url((string) $row->ficha_indicador, PHP_URL_PATH) ?: '') === $filename), 404);
        }

        abort_unless(Schema::hasTable('observatorio_publicaciones'), 404);
        $conflictsWithNativeId = $map->source_id !== $map->target_id
            && ObservatorioPublicacion::withoutGlobalScopes()->whereKey($map->source_id)->where('tipo', 'REPORTE')->exists();
        $conflictsWithLegacyId = $hasLegacyReports && $map->source_kind === 'compatibility'
            && DB::table('reportes')->where('id', $map->source_id)->exists();
        abort_if($conflictsWithNativeId || $conflictsWithLegacyId, 409, 'Identidad ambigua; utiliza la biblioteca de publicaciones.');

        $publication = ObservatorioPublicacion::query()->whereKey($map->target_id)->where('tipo', 'REPORTE')->first();
        abort_unless($publication, 404);
        $this->authorizeRead($request, $publication);
        return $this->readPdf->execute($request->user('sanctum') ?: $request->user(),
            $publication, $request->query('context') === 'management');
    }
}
