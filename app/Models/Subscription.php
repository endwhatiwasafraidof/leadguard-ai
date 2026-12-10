<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'plan',
        'status',
        'leads_limit',
        'leads_used',
        'starts_at',
        'ends_at',
        'auto_renew',
    ];

    protected function casts(): array
    {
        return [
            'leads_limit' => 'integer',
            'leads_used' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'auto_renew' => 'boolean',
        ];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}