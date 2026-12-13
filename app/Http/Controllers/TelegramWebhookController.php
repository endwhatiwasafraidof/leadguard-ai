<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Telegram\ConsumeTelegramWebhookLimitAction;
use App\Actions\Telegram\FindWebhookIntegrationAction;
use App\Actions\Telegram\NormalizeTelegramUpdateAction;
use App\Http\Middleware\LimitTelegramWebhookBody;
use App\Jobs\ProcessTelegramUpdateJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Throwable;

final class TelegramWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $webhookSecret,
        FindWebhookIntegrationAction $action,
        ConsumeTelegramWebhookLimitAction $limit,
        NormalizeTelegramUpdateAction $normalize,
    ): JsonResponse {
        $integration = $action->execute($webhookSecret);
        $headers = $request->headers->all('X-Telegram-Bot-Api-Secret-Token');
        $header = $headers[0] ?? null;
        $expected = $integration->webhook_header_secret;
        if (count($headers) !== 1 || ! is_string($header) || $header === ''
            || ! is_string($expected) || $expected === '' || ! hash_equals($expected, $header)) {
            return response()->json(['ok' => false], 403);
        }

        $limit->execute($integration->id);
        $mediaType = strtolower(trim(explode(';', $request->header('Content-Type', ''), 2)[0]));
        if ($mediaType !== 'application/json') {
            return response()->json(['ok' => false], 415);
        }

        $payload = $normalize->execute($request->attributes->get(LimitTelegramWebhookBody::BODY));
        if ($payload !== null) {
            $limit->execute($integration->id, $payload['message']['chat']['id']);
            try {
                Bus::dispatch(new ProcessTelegramUpdateJob($integration->id, $payload));
            } catch (Throwable $exception) {
                // Queue-driver exception messages can contain the job body (e.g. database INSERT).
                Log::error('Telegram update dispatch failed.', ['integration_id' => $integration->id, 'exception' => $exception::class]);

                return response()->json(['ok' => false], 503);
            }
        }

        return response()->json(['ok' => true]);
    }
}
