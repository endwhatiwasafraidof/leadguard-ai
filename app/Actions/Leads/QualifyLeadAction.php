<?php

declare(strict_types=1);

namespace App\Actions\Leads;

use App\Contracts\LeadAnalyzerInterface;
use App\Models\KnowledgeItem;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Subscription;
use App\Models\TelegramIntegration;
use App\Models\Workspace;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class QualifyLeadAction
{
    public function __construct(private readonly LeadAnalyzerInterface $analyzer, private readonly TelegramBotService $telegram) {}

    /** @param array{external_chat_id: string, telegram_username: ?string, client_name: ?string} $sender */
    public function execute(TelegramIntegration $integration, array $sender, string $incomingText, string $telegramMessageId, bool $simulate = false): ?Lead
    {
        if (! $integration->is_active) {
            return null;
        }
        $outgoing = DB::transaction(function () use ($integration, $sender, $incomingText, $telegramMessageId, $simulate): ?Message {
            // One lock order for quota accounting, first-contact creation and repeated updates.
            Workspace::whereKey($integration->workspace_id)->lockForUpdate()->firstOrFail();
            $lead = Lead::withoutGlobalScope('workspace')->where('workspace_id', $integration->workspace_id)
                ->where('external_chat_id', $sender['external_chat_id'])->lockForUpdate()->first();
            if ($lead !== null) {
                $incoming = Message::withoutGlobalScope('workspace')->where('workspace_id', $integration->workspace_id)
                    ->where('lead_id', $lead->id)->where('direction', 'incoming')->where('telegram_message_id', $telegramMessageId)->first();
                if ($incoming !== null) {
                    return Message::withoutGlobalScope('workspace')->where('workspace_id', $integration->workspace_id)
                        ->where('lead_id', $lead->id)->where('direction', 'outgoing')
                        ->where('ai_metadata->incoming_message_id', $incoming->id)->first();
                }
            } else {
                $subscription = Subscription::withoutGlobalScope('workspace')->where('workspace_id', $integration->workspace_id)
                    ->where('status', 'active')->where('starts_at', '<=', now())
                    ->where(fn (Builder $query): Builder => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->orderByDesc('starts_at')->orderByDesc('id')->lockForUpdate()->first();
                // Do not create an uncharged lead that could bypass quota on the next message.
                if ($subscription === null || $subscription->leads_used >= $subscription->leads_limit) {
                    return null;
                }
                $subscription->increment('leads_used');
                $lead = Lead::create([
                    'workspace_id' => $integration->workspace_id, 'telegram_integration_id' => $integration->id,
                    'external_chat_id' => $sender['external_chat_id'],
                    'telegram_username' => $sender['telegram_username'], 'client_name' => $sender['client_name'],
                ]);
            }
            $lead->fill(array_filter([
                'client_name' => $sender['client_name'], 'telegram_username' => $sender['telegram_username'],
            ], fn (?string $value): bool => $value !== null));
            $incoming = Message::create([
                'workspace_id' => $integration->workspace_id, 'lead_id' => $lead->id,
                'direction' => 'incoming', 'sender_type' => 'client', 'content' => $incomingText, 'telegram_message_id' => $telegramMessageId,
            ]);
            $knowledge = KnowledgeItem::withoutGlobalScope('workspace')->where('workspace_id', $integration->workspace_id)
                ->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
            $history = Message::withoutGlobalScope('workspace')->where('workspace_id', $integration->workspace_id)
                ->where('lead_id', $lead->id)->orderByDesc('id')->limit(15)->get()->reverse()->values();
            $wasHandedOff = $lead->status === 'handoff';
            $result = $this->analyzer->analyze($lead, $incomingText, $knowledge, $history);
            $lead->fill([
                'score' => $result->score, 'temperature' => $result->temperature,
                'status' => $wasHandedOff ? 'handoff' : $result->status,
                'client_name' => $result->clientName ?? $lead->client_name, 'phone' => $result->phone,
                'email' => $result->email, 'ai_summary' => $result->summary,
                'extracted_data' => $result->extractedData, 'last_message_at' => now(),
            ])->save();

            $notifyOwner = ! $simulate && $result->shouldNotifyOwner && ! $wasHandedOff;
            $alert = $notifyOwner && $integration->manager_chat_id ? [
                'integration_id' => $integration->id,
                'chat_id' => $integration->manager_chat_id,
                'text' => $this->ownerCard($lead),
            ] : null;

            return Message::create([
                'workspace_id' => $integration->workspace_id, 'lead_id' => $lead->id,
                'direction' => 'outgoing', 'sender_type' => 'ai', 'content' => $result->replyText,
                'ai_metadata' => [...$result->metadata, 'incoming_message_id' => $incoming->id,
                    'delivered' => false, 'simulation' => $simulate, 'notify_owner' => $notifyOwner,
                    'owner_alert' => $alert],
            ]);
        });

        if ($outgoing === null) {
            return null;
        }
        if ($simulate) {
            return Lead::withoutGlobalScope('workspace')->where('workspace_id', $integration->workspace_id)->findOrFail($outgoing->lead_id);
        }
        // Persist analysis before HTTP calls. Retries reuse the saved answer and quota.
        $delivered = DB::transaction(function () use ($integration, $outgoing): bool {
            Workspace::whereKey($integration->workspace_id)->lockForUpdate()->firstOrFail();
            $message = Message::withoutGlobalScope('workspace')->where('workspace_id', $integration->workspace_id)->findOrFail($outgoing->id);
            $lead = Lead::withoutGlobalScope('workspace')->where('workspace_id', $integration->workspace_id)->findOrFail($message->lead_id);
            $metadata = $message->ai_metadata ?? [];
            if (! ($metadata['delivered'] ?? false)) {
                if (! $this->telegram->sendMessage($integration->bot_token, $lead->external_chat_id, $message->content)) {
                    return false;
                }
                $metadata['delivered'] = true;
                $message->update(['ai_metadata' => $metadata]);
            }
            if (! ($metadata['notify_owner'] ?? false) || $lead->status === 'handoff') {
                return true;
            }

            // A later analysis may already have replaced every field on this lead.
            $alert = $metadata['owner_alert'] ?? null;
            if ($alert === null && array_key_exists('owner_alert', $metadata)) {
                return true; // No recipient when the analysis was saved.
            }
            if (($alert['integration_id'] ?? null) !== $integration->id
                || ! is_string($alert['chat_id'] ?? null) || $alert['chat_id'] === ''
                || ! is_string($alert['text'] ?? null) || $alert['text'] === '') {
                Log::warning('Skipped Telegram owner alert without a matching snapshot.', ['message_id' => $message->id]);

                return true;
            }
            if (! $this->telegram->sendMessage($integration->bot_token, $alert['chat_id'], $alert['text'])) {
                return false;
            }
            $lead->update(['status' => 'handoff']);

            return true;
        });
        if (! $delivered) {
            throw new RuntimeException('Telegram delivery failed; retry the saved response.');
        }

        return Lead::withoutGlobalScope('workspace')->where('workspace_id', $integration->workspace_id)->findOrFail($outgoing->lead_id);
    }

    private function ownerCard(Lead $lead): string
    {
        $budget = $lead->extracted_data['budget'] ?? null;

        return implode("\n", [
            '🔥 Горячий лид', 'Имя: '.($lead->client_name ?? '—'),
            'Телефон: '.($lead->phone ?? '—'), 'Username: '.($lead->telegram_username ? '@'.ltrim($lead->telegram_username, '@') : '—'),
            'Бюджет: '.(is_scalar($budget) ? (string) $budget : '—'),
            'Скоринг: '.$lead->score.'/100', 'Резюме: '.($lead->ai_summary ?? '—'),
        ]);
    }
}
