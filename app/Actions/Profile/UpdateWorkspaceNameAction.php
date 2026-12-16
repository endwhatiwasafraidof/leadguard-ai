<?php

declare(strict_types=1);

namespace App\Actions\Profile;

use App\Models\User;

final class UpdateWorkspaceNameAction
{
    public function execute(User $user, string $name): void
    {
        abort_unless($user->isOwner() && $user->workspace_id !== null, 403);
        $workspace = $user->workspace;
        abort_unless($workspace !== null && $workspace->id === $user->workspace_id, 403);
        $workspace->update(['name' => $name]);
    }
}
