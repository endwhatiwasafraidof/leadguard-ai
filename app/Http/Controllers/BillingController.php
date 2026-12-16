<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\CreateSubscriptionPaymentAction;
use App\Actions\Billing\ConfirmDemoPaymentAction;
use App\Actions\Billing\GetBillingPageAction;
use App\Actions\Billing\GetDemoPaymentAction;
use App\Http\Requests\CheckoutRequest;
use App\Http\Requests\OwnerWorkspaceRequest;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class BillingController extends Controller
{
    public function index(OwnerWorkspaceRequest $request, GetBillingPageAction $action): Response
    {
        return Inertia::render('Billing/Index', $action->execute($request->user()));
    }

    public function checkout(CheckoutRequest $request, CreateSubscriptionPaymentAction $action): HttpResponse
    {
        return Inertia::location($action->execute($request->user(), $request->validated('plan')));
    }

    public function demo(OwnerWorkspaceRequest $request, Payment $payment, GetDemoPaymentAction $action): Response
    {
        $payment = $action->execute($request->user(), $payment);

        return Inertia::render('Billing/DemoCheckout', [
            'payment' => $payment->only(['id', 'amount', 'currency', 'status']) + ['plan' => $payment->payload['plan']],
            'canConfirm' => $payment->canConfirmDemo(),
        ]);
    }

    public function confirm(OwnerWorkspaceRequest $request, Payment $payment, ConfirmDemoPaymentAction $action): RedirectResponse
    {
        return to_route('billing.index')->with($action->execute($request->user(), $payment));
    }
}
