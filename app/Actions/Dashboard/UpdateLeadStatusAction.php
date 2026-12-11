<?php

declare(strict_types=1);

namespace App\Actions\Dashboard;

use App\Models\Lead;
use App\Models\User;

final class UpdateLeadStatusAction
{
    public function execute(User $user, Lead $lead, string $status): void
    {
        abort_unless($user->workspace_id !== null && $lead->workspace_id === $user->workspace_id, 404);
        $lead->update(['status' => $status]);
    }
}
