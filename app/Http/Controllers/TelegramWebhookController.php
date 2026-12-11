<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Telegram\FindWebhookIntegrationAction;
use App\Jobs\ProcessTelegramUpdateJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, string $webhookSecret, FindWebhookIntegrationAction $action): JsonResponse
    {
        $integration = $action->execute($webhookSecret);
        $header = $request->header('X-Telegram-Bot-Api-Secret-Token');
        abort_if($header !== null && ! hash_equals($integration->webhook_secret, $header), 403);
        ProcessTelegramUpdateJob::dispatch($integration->id, $request->json()->all());

        return response()->json(['ok' => true]);
    }
}
