<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TelegramIntegration extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'bot_username',
        'bot_token',
        'webhook_secret',
        'manager_chat_id',
        'is_active',
        'last_webhook_at',
    ];

    protected $hidden = ['bot_token', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'bot_token' => 'encrypted',
            'is_active' => 'boolean',
            'last_webhook_at' => 'datetime',
        ];
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}