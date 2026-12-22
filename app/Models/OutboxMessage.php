<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutboxMessage extends Model
{
    protected $fillable = ['deduplication_key', 'type', 'payload', 'status', 'attempts', 'sent_at', 'last_error'];

    protected $casts = ['payload' => 'array', 'sent_at' => 'datetime'];
}
