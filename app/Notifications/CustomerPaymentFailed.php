<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use App\Notifications\Concerns\QueuesOutboundMail;

class CustomerPaymentFailed extends Notification implements ShouldQueue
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
            ->subject('Payment needs attention: ' . $this->sale->reference_no)
            ->view('mail.notifications.paymentFailed', [
                'name' => $notifiable->name,
                'sale' => $this->sale,
                'checkoutUrl' => route('store.checkout'),
            ]);
    }
}
