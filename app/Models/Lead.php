<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'telegram_integration_id',
        'external_chat_id',
        'telegram_username',
        'client_name',
        'phone',
        'email',
        'score',
        'temperature',
        'status',
        'ai_summary',
        'extracted_data',
        'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'extracted_data' => 'array',
            'last_message_at' => 'datetime',
        ];
    }

    public function telegramIntegration(): BelongsTo
    {
        return $this->belongsTo(TelegramIntegration::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('created_at');
    }
}