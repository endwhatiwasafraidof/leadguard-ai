<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class ManagerSendResult
{
    private function __construct(
        public string $status,
        public ?string $error = null,
        public ?string $chatId = null,
        public ?int $messageId = null,
        public ?int $retryAfter = null,
    ) {}

    public static function accepted(string $chatId, int $messageId): self
    {
        return new self('delivered', chatId: $chatId, messageId: $messageId);
    }

    public static function refused(string $code, ?int $retryAfter = null): self
    {
        return new self('failed', $code, retryAfter: $retryAfter);
    }

    public static function unknown(string $code): self
    {
        return new self('unknown', $code);
    }

    public static function unavailable(): self
    {
        return new self('skipped', 'integration_unavailable');
    }
}
