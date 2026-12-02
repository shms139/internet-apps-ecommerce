<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ScalabilityProbeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $probeNumber)
    {
    }

    public function handle(): void
    {
        // Deliberately keep this test job busy so multiple workers can pick jobs concurrently.
        sleep(5);

        Log::info('SCALABILITY_WORKER_PROBE', [
            'probe' => $this->probeNumber,
            'host' => gethostname(),
        ]);
    }
}
