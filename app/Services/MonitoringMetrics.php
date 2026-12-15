<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;

class MonitoringMetrics
{
    private const HISTOGRAM_BUCKETS = [
        0.005,
        0.01,
        0.025,
        0.05,
        0.1,
        0.25,
        0.5,
        1.0,
        2.5,
        5.0,
        10.0,
    ];

    private function instance(): string
    {
        return (string) config('monitoring.instance', 'app');
    }

    private function key(string $family): string
    {
        return 'monitoring:v1:'
            . $this->instance()
            . ':'
            . $family;
    }

    private function encode(array $values): string
    {
        return json_encode(
            $values,
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    public function record(
        string $method,
        string $route,
        int $status,
        float $durationSeconds
    ): void {
        $redis = Redis::connection('default');

        $requestField = $this->encode([
            $method,
            $route,
            $status,
        ]);

        // Total HTTP requests.
        $redis->hIncrBy(
            $this->key('http_requests'),
            $requestField,
            1
        );

        // Server-side HTTP errors.
        if ($status >= 500) {
            $redis->hIncrBy(
                $this->key('http_errors'),
                $requestField,
                1
            );
        }

        $durationField = $this->encode([
            $method,
            $route,
        ]);

        // Total request duration.
        $redis->hIncrByFloat(
            $this->key('http_duration_sum'),
            $durationField,
            $durationSeconds
        );

        // Number of measured requests.
        $redis->hIncrBy(
            $this->key('http_duration_count'),
            $durationField,
            1
        );

        // Cumulative histogram buckets.
        foreach (self::HISTOGRAM_BUCKETS as $bucket) {
            if ($durationSeconds <= $bucket) {
                $bucketField = $this->encode([
                    $method,
                    $route,
                    (string) $bucket,
                ]);

                $redis->hIncrBy(
                    $this->key('http_duration_bucket'),
                    $bucketField,
                    1
                );
            }
        }

        // Every observation belongs to the +Inf bucket.
        $infinityField = $this->encode([
            $method,
            $route,
            '+Inf',
        ]);

        $redis->hIncrBy(
            $this->key('http_duration_bucket'),
            $infinityField,
            1
        );
    }

    private function readHash(string $family): array
    {
        $result = Redis::connection('default')
            ->hGetAll($this->key($family));

        return is_array($result) ? $result : [];
    }

    private function decodeField(string $field): array
    {
        $decoded = json_decode($field, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function escapeLabel(string $value): string
    {
        $value = str_replace('\\', '\\\\', $value);
        $value = str_replace("\n", '\n', $value);
        $value = str_replace('"', '\"', $value);

        return $value;
    }

    private function formatLabels(array $labels): string
    {
        $formatted = [];

        foreach ($labels as $name => $value) {
            $formatted[] = $name . '="'
                . $this->escapeLabel((string) $value)
                . '"';
        }

        return '{' . implode(',', $formatted) . '}';
    }

    private function number(mixed $value): string
    {
        $formatted = sprintf('%.12F', (float) $value);

        return rtrim(rtrim($formatted, '0'), '.');
    }

    public function render(): string
    {
        $replica = $this->instance();

        $lines = [
            '# HELP laravel_http_requests_total Total HTTP requests.',
            '# TYPE laravel_http_requests_total counter',

            '# HELP laravel_http_errors_total Total HTTP 5xx errors.',
            '# TYPE laravel_http_errors_total counter',

            '# HELP laravel_http_request_duration_seconds HTTP request duration.',
            '# TYPE laravel_http_request_duration_seconds histogram',
        ];

        // Request counter.
        foreach ($this->readHash('http_requests') as $field => $value) {
            $parts = $this->decodeField((string) $field);

            if (count($parts) !== 3) {
                continue;
            }

            [$method, $route, $status] = $parts;

            $labels = [
                'replica' => $replica,
                'method' => $method,
                'route' => $route,
                'status' => $status,
            ];

            $lines[] = 'laravel_http_requests_total'
                . $this->formatLabels($labels)
                . ' '
                . $value;
        }

        // HTTP 5xx error counter.
        foreach ($this->readHash('http_errors') as $field => $value) {
            $parts = $this->decodeField((string) $field);

            if (count($parts) !== 3) {
                continue;
            }

            [$method, $route, $status] = $parts;

            $labels = [
                'replica' => $replica,
                'method' => $method,
                'route' => $route,
                'status' => $status,
            ];

            $lines[] = 'laravel_http_errors_total'
                . $this->formatLabels($labels)
                . ' '
                . $value;
        }

        // Histogram buckets.
        foreach (
            $this->readHash('http_duration_bucket')
            as $field => $value
        ) {
            $parts = $this->decodeField((string) $field);

            if (count($parts) !== 3) {
                continue;
            }

            [$method, $route, $bucket] = $parts;

            $labels = [
                'replica' => $replica,
                'method' => $method,
                'route' => $route,
                'le' => $bucket,
            ];

            $lines[] = 'laravel_http_request_duration_seconds_bucket'
                . $this->formatLabels($labels)
                . ' '
                . $value;
        }

        // Histogram sum.
        foreach (
            $this->readHash('http_duration_sum')
            as $field => $value
        ) {
            $parts = $this->decodeField((string) $field);

            if (count($parts) !== 2) {
                continue;
            }

            [$method, $route] = $parts;

            $labels = [
                'replica' => $replica,
                'method' => $method,
                'route' => $route,
            ];

            $lines[] = 'laravel_http_request_duration_seconds_sum'
                . $this->formatLabels($labels)
                . ' '
                . $this->number($value);
        }

        // Histogram count.
        foreach (
            $this->readHash('http_duration_count')
            as $field => $value
        ) {
            $parts = $this->decodeField((string) $field);

            if (count($parts) !== 2) {
                continue;
            }

            [$method, $route] = $parts;

            $labels = [
                'replica' => $replica,
                'method' => $method,
                'route' => $route,
            ];

            $lines[] = 'laravel_http_request_duration_seconds_count'
                . $this->formatLabels($labels)
                . ' '
                . $value;
        }

        return implode("\n", $lines) . "\n";
    }
}
