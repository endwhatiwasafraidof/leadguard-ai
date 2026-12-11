<?php

declare(strict_types=1);

namespace App\Actions\KnowledgeBase;

use App\Models\KnowledgeItem;
use App\Models\User;
use Illuminate\Support\Arr;

final class SaveKnowledgeItemAction
{
    /** @param array{title: string, category: string, content: string, is_active: bool|int|string, sort_order?: int} $data */
    public function execute(User $user, array $data, ?KnowledgeItem $item = null): KnowledgeItem
    {
        abort_unless($user->workspace_id !== null, 403);
        abort_if($item !== null && $item->workspace_id !== $user->workspace_id, 404);

        $item ??= new KnowledgeItem(['workspace_id' => $user->workspace_id]);
        $item->fill(Arr::only($data, ['title', 'category', 'content', 'is_active', 'sort_order']));
        $item->save();

        return $item;
    }
}
