<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    protected $fillable = [
        'scope',
        'key',
        'request_hash',
        'status',
        'expires_at',
        'lease_token',
        'resource_id',
        'response',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'response' => 'array',
    ];
}
