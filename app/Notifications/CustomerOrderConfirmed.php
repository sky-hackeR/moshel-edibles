<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use App\Notifications\Concerns\QueuesOutboundMail;

class CustomerOrderConfirmed extends Notification implements ShouldQueue
{
    use QueuesOutboundMail;

    public $sale;

    public function __construct($sale)
    {
        $this->sale = $sale;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->mailer('order')
            ->subject(($this->sale->order_status === 'payment_review' ? 'Payment received, order under review: ' : 'Order confirmed: ') . $this->sale->reference_no)
            ->view('mail.notifications.orderUpdate', [
                'name' => $notifiable->name,
                'sale' => $this->sale,
                'accountUrl' => route('customer.account'),
            ]);
    }
}
