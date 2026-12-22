<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\SerializesModels;

abstract class QueuedMailable extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

}
