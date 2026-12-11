<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class HandlePaymentWebhookAction
{
    public function __construct(private readonly PaymentGatewayInterface $gateway) {}

    public function execute(string $externalPaymentId): void
    {
        $payment = Payment::withoutGlobalScope('workspace')->where('provider', config('services.billing.driver'))
            ->where('external_payment_id', $externalPaymentId)->first();
        if ($payment === null || $payment->status === 'succeeded') {
            return;
        }
        // Only provider data can confirm payment; never trust amounts or tenant IDs in a webhook.
        $verified = $this->gateway->fetch($externalPaymentId);
        if (($verified['id'] ?? null) !== $externalPaymentId || ($verified['status'] ?? null) !== 'succeeded' || ($verified['paid'] ?? false) !== true) {
            return;
        }
        if (($verified['amount']['value'] ?? null) !== $payment->amount || ($verified['amount']['currency'] ?? null) !== $payment->currency) {
            throw new RuntimeException('Payment amount mismatch.');
        }

        DB::transaction(function () use ($payment): void {
            $workspace = Workspace::whereKey($payment->workspace_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'succeeded') {
                return;
            }
            $oldSubscriptions = Subscription::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->where('status', 'active')->lockForUpdate()->get();
            foreach ($oldSubscriptions as $old) {
                $old->update(['status' => 'canceled']);
            }
            $subscription = Subscription::create([
                'workspace_id' => $workspace->id, 'plan' => $locked->payload['plan'], 'status' => 'active',
                'leads_limit' => $locked->payload['leads_limit'], 'leads_used' => 0,
                'starts_at' => now(), 'ends_at' => now()->addDays(30), 'auto_renew' => false,
            ]);
            $locked->update(['status' => 'succeeded', 'paid_at' => now(), 'subscription_id' => $subscription->id]);
            $workspace->update(['plan' => $subscription->plan]);
        });
    }
}
