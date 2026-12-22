<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ApprovalRequest extends Model
{
    protected $fillable = [
        'requester_staff_id', 'action', 'dedupe_key', 'status', 'payload', 'reason', 'expires_at',
        'decided_by_admin_id', 'decided_at', 'decision_note', 'executed_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'expires_at' => 'datetime',
        'decided_at' => 'datetime',
        'executed_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($request) {
            if (empty($request->uuid)) {
                $request->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName()
    {
        return 'uuid';
    }

    public function requester()
    {
        return $this->belongsTo(Staff::class, 'requester_staff_id');
    }

    public function decidedBy()
    {
        return $this->belongsTo(Admin::class, 'decided_by_admin_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending' && $this->expires_at?->isFuture();
    }

    public function isExpired(): bool
    {
        return $this->status === 'expired'
            || ($this->status === 'pending' && $this->expires_at?->isPast());
    }

    public function actionLabel(): string
    {
        return [
            'sales.void' => 'Sale Void',
            'inventory.product.clear' => 'Clear Product Stock',
            'inventory.ingredient.clear' => 'Clear Ingredient Stock',
        ][$this->action] ?? ucfirst(str_replace(['.', '_'], ' ', $this->action));
    }

    public function targetLabel(): ?string
    {
        return $this->payload['reference_no']
            ?? $this->payload['item_name']
            ?? null;
    }
}
