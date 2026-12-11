<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PaymentWebhookRequest;
use App\Jobs\ProcessPaymentWebhookJob;
use Illuminate\Http\JsonResponse;

final class PaymentWebhookController extends Controller
{
    public function __invoke(PaymentWebhookRequest $request): JsonResponse
    {
        if ($request->validated('event') === 'payment.succeeded' && $request->validated('object.status') === 'succeeded') {
            ProcessPaymentWebhookJob::dispatch($request->validated('object.id'));
        }

        return response()->json(['ok' => true]);
    }
}
