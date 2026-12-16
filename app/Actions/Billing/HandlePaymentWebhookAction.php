<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Services\Billing\BillingEnvironment;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class HandlePaymentWebhookAction
{
    public function __construct(private readonly PaymentGatewayInterface $gateway) {}

    public function execute(string $externalPaymentId): bool
    {
        // Jobs queued before an environment or driver switch must obey the worker's current policy.
        $driver = BillingEnvironment::enabledDriver();
        if ($driver === null) {
            return false;
        }

        $payment = Payment::withoutGlobalScope('workspace')->where('provider', $driver)
            ->where('external_payment_id', $externalPaymentId)->first();
        if ($payment === null || $payment->status === 'succeeded'
            || $payment->provider !== $driver || $payment->external_payment_id !== $externalPaymentId) {
            return false;
        }
        // Only provider data can confirm payment; never trust amounts or tenant IDs in a webhook.
        $verified = $this->gateway->fetch($externalPaymentId);
        if ($driver === 'yookassa' && ! BillingEnvironment::allowsTestPayments() && ($verified['test'] ?? null) !== false) {
            return false;
        }
        if (($verified['id'] ?? null) !== $externalPaymentId || ($verified['status'] ?? null) !== 'succeeded' || ($verified['paid'] ?? false) !== true) {
            return false;
        }
        if (($verified['amount']['value'] ?? null) !== $payment->amount || ($verified['amount']['currency'] ?? null) !== $payment->currency) {
            throw new RuntimeException('Payment amount mismatch.');
        }

        return DB::transaction(function () use ($payment): bool {
            $workspace = Workspace::whereKey($payment->workspace_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'succeeded'
                || $locked->provider !== $payment->provider || $locked->external_payment_id !== $payment->external_payment_id
                || $locked->amount !== $payment->amount || $locked->currency !== $payment->currency) {
                return false;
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

            return true;
        });
    }
}
