<?php

declare(strict_types=1);

namespace App\Actions\Dashboard;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class GetWorkspaceContextAction
{
    /** @return array{workspace: array<string, mixed>|null, subscription: array<string, mixed>|null} */
    public function execute(?User $user): array
    {
        $workspace = $user?->workspace;
        $subscription = $workspace === null ? null : Subscription::query()
            ->where('workspace_id', $workspace->id)
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where(fn (Builder $query): Builder => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderByDesc('starts_at')->orderByDesc('id')->first();

        return [
            'workspace' => $workspace?->only(['id', 'name', 'slug', 'plan']),
            'subscription' => $subscription?->only(['plan', 'status', 'leads_limit', 'leads_used', 'ends_at']),
        ];
    }
}
