<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class TelegramIntegration extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'bot_username',
        'bot_token',
        'bot_id',
        'config_version',
        'webhook_secret',
        'manager_chat_id',
        'is_active',
        'last_webhook_at',
    ];

    protected $hidden = ['bot_token', 'webhook_secret', 'webhook_header_secret'];

    protected static function booted(): void
    {
        static::creating(static function (self $integration): void {
            $integration->prepareWebhookHeaderSecret();
        });
    }

    public function prepareWebhookHeaderSecret(): void
    {
        $this->webhook_header_secret ??= Str::random(64);
    }

    public function webhookUrl(): string
    {
        return rtrim(config('app.url'), '/').'/api/webhooks/telegram/'.$this->webhook_secret;
    }

    protected function casts(): array
    {
        return [
            'bot_token' => 'encrypted',
            'bot_id' => 'integer',
            'config_version' => 'integer',
            'webhook_header_secret' => 'encrypted',
            'is_active' => 'boolean',
            'last_webhook_at' => 'datetime',
        ];
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
