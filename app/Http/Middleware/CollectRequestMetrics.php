<?php

namespace App\Http\Middleware;

use App\Services\MonitoringMetrics;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class CollectRequestMetrics
{
    public function __construct(
        private readonly MonitoringMetrics $metrics
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);
        $statusCode = 500;

        try {
            $response = $next($request);

            $statusCode = $response->getStatusCode();

            return $response;
        } catch (Throwable $exception) {
            $statusCode = $this->exceptionStatus($exception);

            throw $exception;
        } finally {
            $durationSeconds = max(
                0.0,
                (hrtime(true) - $startedAt) / 1_000_000_000
            );

            $route = $request->route();

            $routeLabel = is_object($route)
                && method_exists($route, 'uri')
                    ? $route->uri()
                    : 'unmatched';

            try {
                $this->metrics->record(
                    strtoupper($request->method()),
                    $routeLabel,
                    $statusCode,
                    $durationSeconds
                );
            } catch (Throwable $metricsException) {
                // Metrics collection must not break the user's request.
                report($metricsException);
            }
        }
    }

    private function exceptionStatus(Throwable $exception): int
    {
        return match (true) {
            $exception instanceof HttpExceptionInterface =>
                $exception->getStatusCode(),

            $exception instanceof AuthenticationException => 401,

            $exception instanceof AuthorizationException => 403,

            $exception instanceof ValidationException => 422,

            $exception instanceof ModelNotFoundException => 404,

            default => 500,
        };
    }
}
