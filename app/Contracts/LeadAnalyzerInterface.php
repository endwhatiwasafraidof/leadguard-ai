<?php

declare(strict_types=1);

namespace App\Contracts;

use App\DTOs\LeadAnalysisResult;
use App\Models\KnowledgeItem;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Support\Collection;

interface LeadAnalyzerInterface
{
    /**
     * @param Collection<int, KnowledgeItem> $knowledgeItems
     * @param Collection<int, Message> $conversationHistory
     */
    public function analyze(
        Lead $lead,
        string $incomingMessage,
        Collection $knowledgeItems,
        Collection $conversationHistory,
    ): LeadAnalysisResult;
}