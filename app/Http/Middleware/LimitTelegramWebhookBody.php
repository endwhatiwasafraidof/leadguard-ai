<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Response;

final class LimitTelegramWebhookBody
{
    public const PATH = 'api/webhooks/telegram/*';

    public const BODY = 'telegram_webhook_body';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->getRealMethod() !== 'POST' || ! $request->is(self::PATH)) {
            return $next($request);
        }

        $limit = config('services.telegram.max_body_bytes');
        if ($limit < 1 || $limit === PHP_INT_MAX) {
            throw new \LogicException('Invalid Telegram webhook body limit.');
        }
        if ((int) $request->server('CONTENT_LENGTH') > $limit) {
            return response()->json(['ok' => false], 413);
        }
        $body = stream_get_contents($request->getContent(true), $limit + 1);
        if ($body === false) {
            return response()->json(['ok' => false], 400);
        }
        if (strlen($body) > $limit) {
            return response()->json(['ok' => false], 413);
        }

        // Global input transformers must not decode or trim unauthenticated JSON.
        $request->setJson(new InputBag);
        $request->attributes->set(self::BODY, $body);

        return $next($request);
    }
}
