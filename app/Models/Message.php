<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use BelongsToWorkspace;

    protected $hidden = ['ai_metadata'];

    protected $fillable = [
        'workspace_id',
        'lead_id',
        'direction',
        'sender_type',
        'content',
        'telegram_message_id',
        'ai_metadata',
    ];

    protected function casts(): array
    {
        return [
            'ai_metadata' => 'array',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
