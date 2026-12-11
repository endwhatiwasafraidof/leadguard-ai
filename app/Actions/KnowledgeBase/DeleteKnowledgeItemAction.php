<?php

declare(strict_types=1);

namespace App\Actions\KnowledgeBase;

use App\Models\KnowledgeItem;
use App\Models\User;

final class DeleteKnowledgeItemAction
{
    public function execute(User $user, KnowledgeItem $item): void
    {
        abort_unless($user->workspace_id !== null && $item->workspace_id === $user->workspace_id, 404);
        $item->delete();
    }
}
