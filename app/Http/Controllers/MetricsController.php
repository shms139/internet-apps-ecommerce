<?php

namespace App\Http\Controllers;

use App\Services\MonitoringMetrics;
use Illuminate\Http\Response;

class MetricsController
{
    public function __invoke(MonitoringMetrics $metrics): Response
    {
        return response()->make(
            $metrics->render(),
            200,
            [
                'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]
        );
    }
}
