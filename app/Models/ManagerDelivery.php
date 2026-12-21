<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

final class ManagerDelivery extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id', 'lead_id', 'message_id', 'telegram_integration_id', 'chat_id', 'card',
        'status', 'available_at', 'current_attempt_id', 'lease_expires_at', 'error_code',
    ];

    protected $visible = ['id'];

    protected function casts(): array
    {
        return ['available_at' => 'immutable_datetime', 'lease_expires_at' => 'immutable_datetime'];
    }
}
