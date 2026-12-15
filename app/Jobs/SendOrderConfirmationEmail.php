<?php

namespace App\Jobs;

use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendOrderConfirmationEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [10, 30];

    public int $timeout = 90;

    public string $correlationId;

    public function __construct(
        public int $orderId,
        ?string $correlationId = null
    ) {
        $this->correlationId = $correlationId
            ?? (string) \Illuminate\Support\Str::uuid();

        $this->onConnection('rabbitmq');
        $this->onQueue('emails');
    }

    private function logContext(string $event, array $extra = []): array
    {
        return array_merge([
            'service' => 'queue-worker',
            'instance' => gethostname(),
            'event' => $event,
            'correlation_id' => $this->correlationId,
            'order_id' => $this->orderId,
            'queue' => 'emails',
        ], $extra);
    }

    public function handle(): void
    {
        Log::channel('observability')->info(
            'email_job_started',
            $this->logContext('email_job_started')
        );

        $order = Order::with(['user', 'items.product'])
            ->find($this->orderId);

        if (! $order) {
            Log::channel('observability')->warning(
                'email_job_order_not_found',
                $this->logContext('email_job_order_not_found')
            );

            return;
        }

        $email = $order->user?->email;

        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::channel('observability')->warning(
                'email_job_invalid_recipient',
                $this->logContext('email_job_invalid_recipient')
            );

            return;
        }

        Mail::to($email)->send(
            new OrderConfirmationMail($order)
        );

        Log::channel('observability')->info(
            'email_job_completed',
            $this->logContext('email_job_completed')
        );
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('observability')->error(
            'email_job_failed',
            $this->logContext(
                'email_job_failed',
                [
                    'exception_class' => $exception::class,
                ]
            )
        );
    }
}
