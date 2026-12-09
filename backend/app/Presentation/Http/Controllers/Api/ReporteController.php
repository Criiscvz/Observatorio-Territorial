<?php

declare(strict_types=1);

namespace App\Presentation\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Eloquent\Models\ReporteModel;
use App\Presentation\Http\Responses\PublicationPdfResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Presentation\Http\Requests\Publicacion\PublicationReadRequest;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Reportes', description: 'Reportes e indicadores del observatorio')]
class ReporteController extends Controller
{
    public function __construct(
        private readonly PublicationPdfResponse $pdfResponse,
    ) {}

    #[OA\Get(
        path: '/reportes/fichas/{filename}',
        summary: 'Descargar ficha de indicador',
        tags: ['Reportes'],
        parameters: [
            new OA\Parameter(name: 'filename', in: 'path', required: true, schema: new OA\Schema(type: 'string'))
        ],
        responses: [
            new OA\Response(response: 200, description: 'Archivo de la ficha'),
            new OA\Response(response: 404, description: 'No encontrada')
        ]
    )]
    public function ficha(PublicationReadRequest $request, string $filename)
    {
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $filename)) {
            return response()->json(['message' => 'Ficha no encontrada'], 404)
                ->header('Access-Control-Allow-Origin', '*')
                ->header('Cross-Origin-Resource-Policy', 'cross-origin');
        }

        if ($file = app(\App\Application\Publicaciones\LegacyPublicationBridge::class)->file($request, $filename)) {
            return $this->pdfResponse->make($file);
        }
        $path = 'public/fichas/' . $filename;

        if (!Schema::hasTable('reportes') || !Storage::exists($path)) {
            return response()->json(['message' => 'Ficha no encontrada'], 404)
                ->header('Access-Control-Allow-Origin', '*')
                ->header('Cross-Origin-Resource-Policy', 'cross-origin');
        }

        // Validación de paywall para descargas/fichas de suscriptor
        $reports = ReporteModel::withTrashed()->where('ficha_indicador', 'like', '%' . $filename)->get()
            ->filter(fn ($report) => basename(parse_url((string) $report->ficha_indicador, PHP_URL_PATH) ?: '') === $filename);
        if ($reports->isEmpty() || $reports->contains(fn ($report) => ! $this->canViewLegacyContent($request, $report))) {
            return response()->json(['message' => 'Ficha no encontrada'], 404)
                ->header('Access-Control-Allow-Origin', '*')
                ->header('Cross-Origin-Resource-Policy', 'cross-origin');
        }

        if ($reports->contains(fn ($report) => $report->visibilidad === 'suscriptor')) {
            $user = $request->user('sanctum');
            if (!$this->isSubscriber($user)) {
                return response()->json(['message' => 'Acceso exclusivo para suscriptores.'], 403)
                    ->header('Access-Control-Allow-Origin', '*')
                    ->header('Cross-Origin-Resource-Policy', 'cross-origin');
            }
        }

        $file = Storage::get($path);
        $mimeType = Storage::mimeType($path);

        return response($file, 200)
            ->header('Content-Type', $mimeType)
            ->header('Cache-Control', 'private, no-store')
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Cross-Origin-Resource-Policy', 'cross-origin');
    }

    private function canViewLegacyContent(Request $request, $reporte): bool
    {
        if ($reporte->deleted_at !== null
            || ! in_array($reporte->visibilidad ?? 'publico', ['publico', 'suscriptor'], true)
            || ($reporte->departamento_id !== null && (! $reporte->departamento || ! $reporte->departamento->publico))) {
            return false;
        }

        return true;
    }

    private function isSubscriber($user): bool
    {
        return $user && in_array($user->rol, ['ADMIN', 'SUBSCRIBER', 'SUSCRIPTOR', 'SUBSCRIPTOR'], true);
    }
}
