<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

final class ManagerDeliveryAttempt extends Model
{
    use BelongsToWorkspace;

    public $timestamps = false;

    protected $fillable = [
        'workspace_id', 'manager_delivery_id', 'number', 'status', 'started_at', 'finished_at',
        'error_code', 'telegram_chat_id', 'telegram_message_id',
    ];

    protected $visible = ['id'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }
}
