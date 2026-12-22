<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    protected $fillable = ['scope', 'key', 'request_hash', 'status', 'resource_id', 'response'];

    protected $casts = ['response' => 'array'];
}
