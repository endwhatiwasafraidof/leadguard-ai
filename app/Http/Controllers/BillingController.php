<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\CreateSubscriptionPaymentAction;
use App\Actions\Billing\GetBillingPageAction;
use App\Actions\Billing\GetDemoPaymentAction;
use App\Actions\Billing\HandlePaymentWebhookAction;
use App\Http\Requests\CheckoutRequest;
use App\Http\Requests\WorkspaceRequest;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class BillingController extends Controller
{
    public function index(WorkspaceRequest $request, GetBillingPageAction $action): Response
    {
        return Inertia::render('Billing/Index', $action->execute($request->user()));
    }

    public function checkout(CheckoutRequest $request, CreateSubscriptionPaymentAction $action): HttpResponse
    {
        return Inertia::location($action->execute($request->user(), $request->validated('plan')));
    }

    public function demo(WorkspaceRequest $request, Payment $payment, GetDemoPaymentAction $action): Response
    {
        $payment = $action->execute($request->user(), $payment);

        return Inertia::render('Billing/DemoCheckout', [
            'payment' => $payment->only(['id', 'amount', 'currency', 'status']) + ['plan' => $payment->payload['plan']],
            'canConfirm' => $payment->status !== 'succeeded' && filled($payment->external_payment_id),
        ]);
    }

    public function confirm(WorkspaceRequest $request, Payment $payment, GetDemoPaymentAction $guard, HandlePaymentWebhookAction $action): RedirectResponse
    {
        $payment = $guard->execute($request->user(), $payment);
        $action->execute($payment->external_payment_id);

        return to_route('billing.index')->with('success', 'Демо-оплата подтверждена. Тариф активирован на 30 дней.');
    }
}
