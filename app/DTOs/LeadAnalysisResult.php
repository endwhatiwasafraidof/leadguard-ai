<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class LeadAnalysisResult
{
    /**
     * @param array<string, mixed> $extractedData
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public int $score,
        public string $temperature,
        public string $status,
        public ?string $clientName,
        public ?string $phone,
        public ?string $email,
        public string $summary,
        public array $extractedData,
        public string $replyText,
        public bool $shouldNotifyOwner,
        public array $metadata = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'score' => $this->score,
            'temperature' => $this->temperature,
            'status' => $this->status,
            'client_name' => $this->clientName,
            'phone' => $this->phone,
            'email' => $this->email,
            'summary' => $this->summary,
            'extracted_data' => $this->extractedData,
            'reply_text' => $this->replyText,
            'should_notify_owner' => $this->shouldNotifyOwner,
            'metadata' => $this->metadata,
        ];
    }
}