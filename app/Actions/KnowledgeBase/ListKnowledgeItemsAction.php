<?php

declare(strict_types=1);

namespace App\Actions\KnowledgeBase;

use App\Models\KnowledgeItem;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class ListKnowledgeItemsAction
{
    /** @return LengthAwarePaginator<int, KnowledgeItem> */
    public function execute(User $user, ?string $category): LengthAwarePaginator
    {
        abort_unless($user->workspace_id !== null, 403);

        return KnowledgeItem::query()->where('workspace_id', $user->workspace_id)
            ->when($category !== null, fn (Builder $query): Builder => $query->where('category', $category))
            ->orderBy('sort_order')->orderByDesc('id')->paginate(20)->withQueryString();
    }
}
