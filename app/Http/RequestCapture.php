<?php

declare(strict_types=1);

namespace App\Http;

use App\Http\Middleware\LimitTelegramWebhookBody;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\InputBag;

final class RequestCapture
{
    public static function capture(): Request
    {
        // Inspect only the path. Laravel's normal capture() would decode JSON before middleware.
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && (new Request(server: $_SERVER))->is(LimitTelegramWebhookBody::PATH)) {
            return Request::createFromGlobals()->setJson(new InputBag);
        }

        return Request::capture();
    }
}
