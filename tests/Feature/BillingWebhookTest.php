<?php

declare(strict_types=1);

use App\Actions\Billing\HandlePaymentWebhookAction;
use App\Jobs\ProcessPaymentWebhookJob;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    config(['services.billing.driver' => 'demo', 'services.billing.webhook_secret' => 'test-secret', 'services.billing.queue_connection' => 'sync']);
    Http::preventStrayRequests();
    $this->workspace = Workspace::create(['name' => 'A', 'slug' => 'a']);
    $this->otherWorkspace = Workspace::create(['name' => 'B', 'slug' => 'b']);
    $this->user = User::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->subscription = Subscription::create(['workspace_id' => $this->workspace->id, 'plan' => 'free', 'status' => 'active', 'leads_limit' => 50, 'leads_used' => 20, 'starts_at' => now(), 'ends_at' => now()->addDays(30)]);
    $this->event = fn (string $id): array => ['type' => 'notification', 'event' => 'payment.succeeded', 'object' => ['id' => $id, 'status' => 'succeeded']];
});

test('demo checkout creates payment using server price and activates chosen plan once', function (): void {
    $this->actingAs($this->user)->post('/billing/checkout', ['plan' => 'pro', 'amount' => 1, 'workspace_id' => $this->otherWorkspace->id])->assertRedirect();
    $payment = Payment::firstOrFail();
    expect($payment->amount)->toBe('1990.00')->and($payment->status)->toBe('pending')
        ->and($payment->workspace_id)->toBe($this->workspace->id)->and(Str::isUuid($payment->idempotency_key))->toBeTrue();
    $this->get($payment->confirmation_url)->assertOk()->assertInertia(fn (Assert $page): Assert => $page->component('Billing/DemoCheckout')->where('payment.plan', 'pro'));
    $this->post(route('billing.demo.confirm', $payment))->assertRedirect(route('billing.index'));
    $active = Subscription::where('status', 'active')->firstOrFail();
    expect($active->plan)->toBe('pro')->and($active->leads_limit)->toBe(500)->and($active->leads_used)->toBe(0)
        ->and($active->auto_renew)->toBeFalse()->and($active->ends_at->diffInDays($active->starts_at, true))->toBe(30.0)
        ->and($this->workspace->fresh()->plan)->toBe('pro')->and($this->subscription->fresh()->status)->toBe('canceled')
        ->and($payment->fresh()->paid_at)->not->toBeNull();
    $this->post(route('billing.demo.confirm', $payment))->assertRedirect();
    $this->assertDatabaseCount('subscriptions', 2);
    Http::assertNothingSent();
});

test('duplicate webhook keeps subscription expiry quota and payment timestamp unchanged', function (): void {
    $this->actingAs($this->user)->post('/billing/checkout', ['plan' => 'business']);
    $payment = Payment::firstOrFail();
    $event = ($this->event)($payment->external_payment_id);
    $this->withHeader('X-Billing-Webhook-Secret', 'test-secret')->postJson('/api/webhooks/yookassa', $event)->assertOk();
    $active = Subscription::where('status', 'active')->firstOrFail();
    $active->update(['leads_used' => 12]);
    $paidAt = $payment->fresh()->paid_at->toISOString();
    $endsAt = $active->ends_at->toISOString();
    $this->travel(2)->days();
    $this->postJson('/api/webhooks/yookassa', $event)->assertOk();
    expect($active->fresh()->leads_used)->toBe(12)->and($active->fresh()->leads_limit)->toBe(2500)
        ->and($active->fresh()->ends_at->toISOString())->toBe($endsAt)->and($payment->fresh()->paid_at->toISOString())->toBe($paidAt);
    $this->assertDatabaseCount('subscriptions', 2);
});

test('billing history and demo confirmation are isolated by workspace', function (): void {
    $foreign = Payment::create(['workspace_id' => $this->otherWorkspace->id, 'provider' => 'demo', 'idempotency_key' => (string) Str::uuid(), 'external_payment_id' => 'private-id', 'amount' => 4990, 'status' => 'pending', 'payload' => ['plan' => 'business', 'leads_limit' => 2500]]);
    $this->actingAs($this->user)->post('/billing/checkout', ['plan' => 'pro']);
    $this->get('/billing')->assertInertia(fn (Assert $page): Assert => $page->component('Billing/Index')->has('payments.data', 1)->where('payments.data.0.plan', 'pro')->missing('payments.data.0.payload'));
    $this->get(route('billing.demo', $foreign))->assertNotFound();
    $this->post(route('billing.demo.confirm', $foreign))->assertNotFound();
    expect($foreign->fresh()->status)->toBe('pending')->and($this->otherWorkspace->fresh()->plan)->toBe('free');
});

test('demo public webhook requires secret and validates payload', function (): void {
    Queue::fake();
    $this->postJson('/api/webhooks/yookassa', ($this->event)('forged'))->assertForbidden();
    $this->withHeader('X-Billing-Webhook-Secret', 'test-secret')->postJson('/api/webhooks/yookassa', [])->assertUnprocessable();
    Queue::assertNothingPushed();
});

test('real webhook queues job without making synchronous network calls', function (): void {
    config(['services.billing.driver' => 'yookassa', 'services.billing.queue_connection' => 'redis']);
    Queue::fake();
    $this->postJson('/api/webhooks/yookassa', ($this->event)('external-id'))->assertOk();
    Queue::assertPushed(ProcessPaymentWebhookJob::class, fn (ProcessPaymentWebhookJob $job): bool => $job->externalPaymentId === 'external-id' && $job->connection === 'redis');
    Http::assertNothingSent();
});

test('YooKassa uses basic auth idempotency header and verifies paid amount before activation', function (): void {
    config(['services.billing.driver' => 'yookassa', 'services.billing.shop_id' => 'shop', 'services.billing.secret_key' => 'secret']);
    Http::fake([
        'api.yookassa.ru/v3/payments' => Http::response(['id' => 'real-id', 'confirmation' => ['confirmation_url' => 'https://yookassa.ru/checkout/test']]),
        'api.yookassa.ru/v3/payments/real-id' => Http::response(['id' => 'real-id', 'status' => 'succeeded', 'paid' => true, 'amount' => ['value' => '1990.00', 'currency' => 'RUB']]),
    ]);
    $this->actingAs($this->user)->post('/billing/checkout', ['plan' => 'pro'])->assertRedirect('https://yookassa.ru/checkout/test');
    $payment = Payment::firstOrFail();
    Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
        && $request->hasHeader('Idempotence-Key', $payment->idempotency_key)
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('shop:secret'))
        && $request['amount']['value'] === '1990.00' && $request['capture'] === true);
    $this->postJson('/api/webhooks/yookassa', ($this->event)('real-id'))->assertOk();
    expect($payment->fresh()->status)->toBe('succeeded')->and($this->workspace->fresh()->plan)->toBe('pro');
    $this->get(route('billing.demo', $payment))->assertNotFound();
    $this->post(route('billing.demo.confirm', $payment))->assertNotFound();
});

test('forged succeeded webhook cannot activate provider pending payment', function (): void {
    config(['services.billing.driver' => 'yookassa', 'services.billing.shop_id' => 'shop', 'services.billing.secret_key' => 'secret']);
    $payment = Payment::create(['workspace_id' => $this->workspace->id, 'provider' => 'yookassa', 'external_payment_id' => 'unpaid', 'idempotency_key' => (string) Str::uuid(), 'amount' => 1990, 'status' => 'pending', 'payload' => ['plan' => 'pro', 'leads_limit' => 500]]);
    Http::fake(['api.yookassa.ru/*' => Http::response(['id' => 'unpaid', 'status' => 'pending', 'paid' => false])]);
    $this->postJson('/api/webhooks/yookassa', ($this->event)('unpaid'))->assertOk();
    expect($payment->fresh()->status)->toBe('pending');
    $this->assertDatabaseCount('subscriptions', 1);
});

test('amount mismatch cannot activate subscription', function (): void {
    config(['services.billing.driver' => 'yookassa', 'services.billing.shop_id' => 'shop', 'services.billing.secret_key' => 'secret']);
    Payment::create(['workspace_id' => $this->workspace->id, 'provider' => 'yookassa', 'external_payment_id' => 'mismatch', 'idempotency_key' => (string) Str::uuid(), 'amount' => 1990, 'status' => 'pending', 'payload' => ['plan' => 'pro', 'leads_limit' => 500]]);
    Http::fake(['api.yookassa.ru/*' => Http::response(['id' => 'mismatch', 'status' => 'succeeded', 'paid' => true, 'amount' => ['value' => '1.00', 'currency' => 'RUB']])]);
    expect(fn () => app(HandlePaymentWebhookAction::class)->execute('mismatch'))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('subscriptions', 1);
    expect($this->workspace->fresh()->plan)->toBe('free');
});

test('unrelated events and unknown payments do not change subscriptions', function (): void {
    Queue::fake();
    $this->withHeader('X-Billing-Webhook-Secret', 'test-secret')->postJson('/api/webhooks/yookassa', ['type' => 'notification', 'event' => 'payment.canceled', 'object' => ['id' => 'unknown', 'status' => 'canceled']])->assertOk();
    Queue::assertNothingPushed();
    app(HandlePaymentWebhookAction::class)->execute('unknown');
    $this->assertDatabaseCount('subscriptions', 1);
});

test('checkout validates plan and requires workspace', function (): void {
    $this->actingAs($this->user)->post('/billing/checkout', ['plan' => 'free'])->assertSessionHasErrors('plan');
    $this->post('/billing/checkout', ['plan' => 'invalid'])->assertSessionHasErrors('plan');
    $this->actingAs(User::factory()->create(['workspace_id' => null]))->get('/billing')->assertForbidden();
    $this->post('/billing/checkout', ['plan' => 'pro'])->assertForbidden();
    $this->assertDatabaseCount('payments', 0);
});

test('guests cannot view billing or checkout', function (): void {
    $this->get('/billing')->assertRedirect('/login');
    $this->post('/billing/checkout', ['plan' => 'pro'])->assertRedirect('/login');
});
