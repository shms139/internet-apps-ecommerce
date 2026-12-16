<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CorrelationIdMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $incomingId = $request->header('X-Correlation-ID');

        // Accept a valid UUID or generate a new one.
        $correlationId = is_string($incomingId)
            && Str::isUuid($incomingId)
                ? strtolower($incomingId)
                : (string) Str::uuid();

        // Make the same ID available throughout this request.
        $request->attributes->set('correlation_id', $correlationId);
        app()->instance('correlation_id', $correlationId);

        $startedAt = hrtime(true);

        try {
            $response = $next($request);

            // Return the ID to the caller.
            $response->headers->set('X-Correlation-ID', $correlationId);

            // Do not generate a log entry for the metrics endpoint itself.
            if (! $request->is('metrics')) {
                Log::channel('observability')->info(
                    'http_request_completed',
                    [
                        'service' => 'laravel',
                        'instance' => config(
                            'monitoring.instance',
                            gethostname()
                        ),
                        'event' => 'http_request_completed',
                        'correlation_id' => $correlationId,
                        'method' => $request->method(),
                        'route' => $request->route()?->uri()
                            ?? $request->path(),
                        'status_code' => $response->getStatusCode(),
                        'duration_ms' => round(
                            (hrtime(true) - $startedAt) / 1_000_000,
                            2
                        ),
                    ]
                );
            }

            return $response;
        } finally {
            app()->forgetInstance('correlation_id');
        }
    }
}
