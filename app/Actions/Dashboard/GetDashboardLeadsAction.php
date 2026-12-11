<?php

declare(strict_types=1);

namespace App\Actions\Dashboard;

use App\Actions\Telegram\GetTelegramIntegrationAction;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class GetDashboardLeadsAction
{
    /** @return array<string, mixed> */
    public function execute(User $user, ?string $temperature, string $search): array
    {
        abort_unless($user->workspace_id !== null, 403);

        $query = Lead::query()->where('workspace_id', $user->workspace_id);
        $metrics = (clone $query)->selectRaw("COUNT(*) as total_leads, COALESCE(SUM(CASE WHEN temperature = 'hot' THEN 1 ELSE 0 END), 0) as hot_leads, COALESCE(AVG(score), 0) as average_score")->first();
        $subscription = app(GetWorkspaceContextAction::class)->execute($user)['subscription'];

        $leads = $query
            ->when($temperature !== null, fn (Builder $query): Builder => $query->where('temperature', $temperature))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $pattern = '%'.$search.'%';
                    $query->where('client_name', 'like', $pattern)
                        ->orWhere('telegram_username', 'like', $pattern)
                        ->orWhere('phone', 'like', $pattern)
                        ->orWhere('extracted_data->phone', 'like', $pattern);
                });
            })
            ->with(['messages' => fn (HasMany $query): HasMany => $query
                ->where('workspace_id', $user->workspace_id)->orderBy('id')])
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return [
            'telegram' => $user->isOwner() ? (function () use ($user): array {
                $integration = app(GetTelegramIntegrationAction::class)->execute($user);

                return ['active' => $integration?->is_active ?? false, 'bot_username' => $integration?->bot_username,
                    'webhook_url' => $integration ? '/api/webhooks/telegram/'.$integration->webhook_secret : null];
            })() : null,
            'metrics' => [
                'total_leads' => (int) $metrics->total_leads,
                'hot_leads' => (int) $metrics->hot_leads,
                'average_score' => round((float) $metrics->average_score, 1),
                'remaining_quota' => max(0, ($subscription['leads_limit'] ?? 0) - ($subscription['leads_used'] ?? 0)),
            ],
            'leads' => $leads,
            'filters' => ['temperature' => $temperature, 'search' => $search],
        ];
    }
}
