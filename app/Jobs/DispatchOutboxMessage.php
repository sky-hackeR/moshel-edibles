<?php

namespace App\Jobs;

use App\Mail\Store\OrderReceived;
use App\Models\OutboxMessage;
use App\Models\Sale;
use App\Notifications\CustomerOrderConfirmed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class DispatchOutboxMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 5;
    public $backoff = [60, 300, 900];

    public function __construct(public int $outboxMessageId)
    {
        $this->onQueue('mail');
    }

    public function handle(): void
    {
        $message = OutboxMessage::lockForUpdate()->findOrFail($this->outboxMessageId);
        if ($message->status === 'sent') {
            return;
        }

        $message->increment('attempts');
        $sale = Sale::with(['customer', 'items.product'])->findOrFail($message->payload['sale_id']);

        if ($message->type === 'customer.order-confirmed' && $sale->customer) {
            $sale->customer->notify(new CustomerOrderConfirmed($sale));
        }

        if ($message->type === 'admin.order-received') {
            Mail::mailer('order')->to($message->payload['email'])->send(new OrderReceived($sale));
        }

        $message->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => null]);
    }

    public function failed(\Throwable $exception): void
    {
        OutboxMessage::whereKey($this->outboxMessageId)->update(['status' => 'failed', 'last_error' => $exception->getMessage()]);
    }
}
