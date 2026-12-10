<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Contracts\LeadAnalyzerInterface;
use App\DTOs\LeadAnalysisResult;
use App\Models\KnowledgeItem;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Support\Collection;

final class DemoLeadAnalyzer implements LeadAnalyzerInterface
{
    public function analyze(
        Lead $lead,
        string $incomingMessage,
        Collection $knowledgeItems,
        Collection $conversationHistory,
    ): LeadAnalysisResult {
        $text = mb_strtolower(trim($incomingMessage));

        if ($this->isSpam($text)) {
            return new LeadAnalysisResult(
                score: 5,
                temperature: 'spam',
                status: 'closed',
                clientName: $lead->client_name,
                phone: $lead->phone,
                email: $lead->email,
                summary: 'Сообщение распознано как спам или нерелевантная рассылка.',
                extractedData: array_merge($lead->extracted_data ?? [], ['spam_detected' => true]),
                replyText: 'Спасибо за обращение. Если у вас появятся вопросы по нашим услугам, напишите здесь.',
                shouldNotifyOwner: false,
                metadata: ['driver' => 'demo', 'confidence' => 0.95],
            );
        }

        $phone = $this->extractPhone($incomingMessage) ?? $lead->phone;
        $email = $this->extractEmail($incomingMessage) ?? $lead->email;
        $budget = $this->extractBudget($incomingMessage) ?? ($lead->extracted_data['budget'] ?? null);
        $hasUrgency = $this->hasUrgency($text);

        $score = max($lead->score, 25);
        if ($phone !== null) {
            $score += 30;
        }
        if ($email !== null) {
            $score += 15;
        }
        if ($budget !== null) {
            $score += 20;
        }
        if ($hasUrgency) {
            $score += 15;
        }
        $score = min(100, $score);

        $temperature = match (true) {
            $score >= 75 => 'hot',
            $score >= 45 => 'warm',
            default => 'cold',
        };

        $status = $score >= 70 ? 'qualified' : 'qualifying';
        $matchedKnowledge = $this->findRelevantKnowledge($text, $knowledgeItems);

        $replyText = $this->buildReply($matchedKnowledge, $phone !== null, $budget !== null);
        $summary = sprintf(
            'Интерес: %s. Контакт: %s. Бюджет: %s.',
            $matchedKnowledge?->title ?? 'общий запрос',
            $phone ?? $email ?? 'не указан',
            $budget ?? 'не уточнён',
        );

        return new LeadAnalysisResult(
            score: $score,
            temperature: $temperature,
            status: $status,
            clientName: $lead->client_name,
            phone: $phone,
            email: $email,
            summary: $summary,
            extractedData: array_filter([
                'budget' => $budget,
                'urgent' => $hasUrgency,
                'matched_topic' => $matchedKnowledge?->title,
            ], static fn (mixed $value): bool => $value !== null && $value !== false),
            replyText: $replyText,
            shouldNotifyOwner: $score >= 70,
            metadata: ['driver' => 'demo', 'tokens_used' => 0],
        );
    }

    private function isSpam(string $text): bool
    {
        foreach (['казино', 'ставки', 'крипт', 'раскрутка канала', 'заработок без вложений'] as $word) {
            if (str_contains($text, $word)) {
                return true;
            }
        }

        return false;
    }

    private function extractPhone(string $raw): ?string
    {
        if (preg_match('/(?:\+7|8)[\s\-]?\(?\d{3}\)?[\s\-]?\d{3}[\s\-]?\d{2}[\s\-]?\d{2}/u', $raw, $matches) === 1) {
            return trim($matches[0]);
        }

        return null;
    }

    private function extractEmail(string $raw): ?string
    {
        if (preg_match('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', $raw, $matches) === 1) {
            return mb_strtolower($matches[0]);
        }

        return null;
    }

    private function extractBudget(string $raw): ?string
    {
        if (preg_match('/(\d[\d\s]{1,9})\s*(?:тыс\.?|к|k|₽|руб\.?|рублей|\$)/iu', $raw, $matches) === 1) {
            return trim($matches[0]);
        }

        return null;
    }

    private function hasUrgency(string $text): bool
    {
        foreach (['срочно', 'сегодня', 'завтра', 'быстро', 'на этой неделе', 'заказать', 'купить'] as $word) {
            if (str_contains($text, $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Collection<int, KnowledgeItem> $knowledgeItems
     */
    private function findRelevantKnowledge(string $text, Collection $knowledgeItems): ?KnowledgeItem
    {
        foreach ($knowledgeItems as $item) {
            $titleWords = preg_split('/\s+/u', mb_strtolower($item->title)) ?: [];
            foreach ($titleWords as $word) {
                if (mb_strlen($word) >= 4 && str_contains($text, $word)) {
                    return $item;
                }
            }
        }

        if (str_contains($text, 'цен') || str_contains($text, 'стоим') || str_contains($text, 'прайс')) {
            return $knowledgeItems->firstWhere('category', 'pricing') ?? $knowledgeItems->first();
        }

        return null;
    }

    private function buildReply(?KnowledgeItem $item, bool $hasPhone, bool $hasBudget): string
    {
        $parts = [];

        if ($item !== null) {
            $parts[] = "По вашему вопросу ({$item->title}): {$item->content}";
        } else {
            $parts[] = 'Здравствуйте! Помогу подобрать решение и рассчитать стоимость.';
        }

        if (! $hasBudget) {
            $parts[] = 'Подскажите, пожалуйста, на какой ориентировочный бюджет и сроки запуска вы рассчитываете?';
        } elseif (! $hasPhone) {
            $parts[] = 'Оставьте, пожалуйста, ваш номер телефона — специалист свяжется с вами с готовым расчётом.';
        } else {
            $parts[] = 'Спасибо, зафиксировал все детали! Передал вашу заявку персональному менеджеру, скоро свяжемся.';
        }

        return implode("\n\n", $parts);
    }
}