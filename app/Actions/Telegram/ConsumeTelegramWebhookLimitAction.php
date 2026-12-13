<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class ConsumeTelegramWebhookLimitAction
{
    public function execute(int $integrationId, ?int $chatId = null): void
    {
        $limiter = new RateLimiter(Cache::store(config('services.telegram.limiter_store')));
        $key = 'telegram:webhook:integration:'.$integrationId;
        $maximum = config('services.telegram.integration_per_minute');
        if ($chatId !== null) {
            $key .= ':chat:'.$chatId;
            $maximum = config('services.telegram.chat_per_minute');
        }

        // Decide from the increment result so concurrent requests cannot all pass a preliminary check.
        if ($limiter->hit($key, 60) > $maximum) {
            throw new TooManyRequestsHttpException(max(1, $limiter->availableIn($key)));
        }
    }
}
