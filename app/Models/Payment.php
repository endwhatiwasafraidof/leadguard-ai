<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'subscription_id',
        'provider',
        'external_payment_id',
        'idempotency_key',
        'amount',
        'currency',
        'status',
        'confirmation_url',
        'payload',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payload' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function canConfirmDemo(): bool
    {
        return $this->status !== 'succeeded' && filled($this->external_payment_id);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
