<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Infrastructure\Observability\RequestTelemetry;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ObserveRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('observability.enabled')) return $next($request);
        $id = (string) Str::uuid();
        $telemetry = app(RequestTelemetry::class);
        try { $telemetry->begin($id); } catch (\Throwable) { $telemetry->reset(); }
        $response = null;
        try {
            try { $response = $next($request); }
            catch (\Throwable $exception) {
                $handler = app(ExceptionHandler::class);
                $handler->report($exception);
                $response = $handler->render($request, $exception);
            }
        } finally {
            // Monitoring must not make a successful operation fail if a sink is unavailable.
            try { $telemetry->finish($request, $response?->getStatusCode() ?? 500); }
            catch (\Throwable) { $telemetry->reset(); }
        }
        $response->headers->set('X-Request-ID', $id);
        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('observability.legacy_publication_usage')) {
            return;
        }

        /** @var \Illuminate\Routing\Route|null $resolvedRoute */
        $resolvedRoute = $request->route();
        $route = $resolvedRoute?->uri();
        if (! in_array($route, ['api/articulos', 'api/articulos/{id}', 'api/reportes', 'api/reportes/{id}'], true)) {
            return;
        }

        try {
            $deadline = config('observability.legacy_publication_usage_until');
            if ($deadline !== null && $deadline !== '') {
                $format = 'Y-m-d\TH:i:s\Z';
                $end = is_string($deadline)
                    ? DateTimeImmutable::createFromFormat('!'.$format, $deadline, new DateTimeZone('UTC'))
                    : false;
                if (! $end || $end->format($format) !== $deadline || $end->getTimestamp() <= now()->getTimestamp()) {
                    return;
                }
            }

            Log::channel('legacy_publication_usage')->info('LEGACY_PUBLICATION_REQUEST', [
                'route' => $route,
                'method' => $request->method(),
                'status' => $response->getStatusCode(),
                'request_id' => $response->headers->get('X-Request-ID'),
            ]);
        } catch (\Throwable) {
            // A logging failure must not affect the HTTP response.
        }
    }
}
