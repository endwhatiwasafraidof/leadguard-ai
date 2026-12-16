<?php

declare(strict_types=1);

use App\Actions\Billing\CreateSubscriptionPaymentAction;
use App\Actions\Billing\HandlePaymentWebhookAction;
use App\Contracts\PaymentGatewayInterface;
use App\Jobs\ProcessPaymentWebhookJob;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    config(['services.billing.driver' => 'demo', 'services.billing.webhook_secret' => 'test-secret', 'services.billing.queue_connection' => 'sync']);
    Http::preventStrayRequests();
    $this->workspace = Workspace::create(['name' => 'A', 'slug' => 'a']);
    $this->otherWorkspace = Workspace::create(['name' => 'B', 'slug' => 'b']);
    $this->user = User::factory()->create(['workspace_id' => $this->workspace->id, 'role' => 'owner']);
    $this->subscription = Subscription::create(['workspace_id' => $this->workspace->id, 'plan' => 'free', 'status' => 'active', 'leads_limit' => 50, 'leads_used' => 20, 'starts_at' => now(), 'ends_at' => now()->addDays(30)]);
    $this->event = fn (string $id): array => ['type' => 'notification', 'event' => 'payment.succeeded', 'object' => ['id' => $id, 'status' => 'succeeded']];
});

// Switch only the booted application's environment after the SQLite guard and RefreshDatabase.
function simulateBillingEnvironment(string $environment): void
{
    app()->instance('env', $environment);
    config(['app.env' => $environment]);
}

function pendingBillingPayment(Workspace $workspace, string $provider): Payment
{
    return Payment::create([
        'workspace_id' => $workspace->id, 'provider' => $provider,
        'external_payment_id' => 'payment-123', 'idempotency_key' => (string) Str::uuid(),
        'amount' => 1990, 'currency' => 'RUB', 'status' => 'pending',
        'payload' => ['plan' => 'pro', 'leads_limit' => 500],
    ]);
}

function fakeYooKassaFetch(Payment $payment, array $fields, int $status = 200): void
{
    config(['services.billing.driver' => 'yookassa', 'services.billing.shop_id' => 'shop', 'services.billing.secret_key' => 'secret']);
    Http::fake([
        'https://api.yookassa.ru/v3/payments/'.$payment->external_payment_id => Http::response([
            'id' => $payment->external_payment_id, 'status' => 'succeeded', 'paid' => true,
            'amount' => ['value' => '1990.00', 'currency' => 'RUB'], ...$fields,
        ], $status),
    ]);
}

function assertBillingUnchanged(Payment $payment, Subscription $subscription): void
{
    $payment->refresh();
    $current = $subscription->fresh();
    expect($payment->status)->toBe('pending')
        ->and($payment->paid_at)->toBeNull()
        ->and($payment->subscription_id)->toBeNull()
        ->and($current->status)->toBe('active')
        ->and($current->leads_used)->toBe(20)
        ->and($current->ends_at->equalTo($subscription->ends_at))->toBeTrue()
        ->and($payment->workspace->plan)->toBe('free');
    test()->assertDatabaseCount('subscriptions', 1);
}

test('demo checkout creates payment using server price and activates chosen plan once', function (string $environment): void {
    simulateBillingEnvironment($environment);
    $this->withSession(['_token' => 'billing-csrf'])->withHeader('X-CSRF-TOKEN', 'billing-csrf');
    $this->actingAs($this->user)->post('/billing/checkout', ['plan' => 'pro', 'amount' => 1, 'workspace_id' => $this->otherWorkspace->id])->assertRedirect();
    $payment = Payment::firstOrFail();
    expect($payment->amount)->toBe('1990.00')->and($payment->status)->toBe('pending')
        ->and($payment->workspace_id)->toBe($this->workspace->id)->and(Str::isUuid($payment->idempotency_key))->toBeTrue();
    $this->get($payment->confirmation_url)->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->component('Billing/DemoCheckout')->where('payment.plan', 'pro')->where('canConfirm', true));
    $this->post(route('billing.demo.confirm', $payment))->assertRedirect(route('billing.index'));
    $this->get($payment->confirmation_url)->assertInertia(fn (Assert $page): Assert => $page
        ->where('payment.status', 'succeeded')->where('canConfirm', false));
    $active = Subscription::where('status', 'active')->firstOrFail();
    expect($active->plan)->toBe('pro')->and($active->leads_limit)->toBe(500)->and($active->leads_used)->toBe(0)
        ->and($active->auto_renew)->toBeFalse()->and($active->ends_at->diffInDays($active->starts_at, true))->toBe(30.0)
        ->and($this->workspace->fresh()->plan)->toBe('pro')->and($this->subscription->fresh()->status)->toBe('canceled')
        ->and($payment->fresh()->paid_at)->not->toBeNull();
    $this->post(route('billing.demo.confirm', $payment))->assertRedirect();
    $this->assertDatabaseCount('subscriptions', 2);
    Http::assertNothingSent();
})->with(['local', 'testing']);

test('demo checkout hides the confirmation action for an incomplete payment', function (): void {
    $payment = pendingBillingPayment($this->workspace, 'demo');
    $payment->update(['external_payment_id' => null]);
    $this->actingAs($this->user)->get(route('billing.demo', $payment))->assertInertia(fn (Assert $page): Assert => $page
        ->where('canConfirm', false)->missing('payment.external_payment_id'));
    Http::assertNothingSent();
});

test('direct demo POST without an external ID never calls the gateway or changes quota', function (?string $externalId): void {
    $payment = pendingBillingPayment($this->workspace, 'demo');
    $payment->update(['external_payment_id' => $externalId]);
    $gateway = Mockery::mock(PaymentGatewayInterface::class);
    $gateway->shouldNotReceive('fetch', 'create');
    app()->instance(PaymentGatewayInterface::class, $gateway);

    $this->actingAs($this->user)->post(route('billing.demo.confirm', $payment))
        ->assertRedirect(route('billing.index'))->assertSessionMissing('success')
        ->assertSessionHas('error', 'У платежа нет внешнего идентификатора. Подтверждение недоступно.');
    assertBillingUnchanged($payment, $this->subscription);
    Http::assertNothingSent();
})->with([null, '', '   ']);

test('direct demo POST activates once and reports a repeat without resetting consumed quota', function (): void {
    $payment = pendingBillingPayment($this->workspace, 'demo');
    $gateway = Mockery::mock(PaymentGatewayInterface::class);
    $gateway->shouldReceive('fetch')->once()->with($payment->external_payment_id)->andReturn([
        'id' => $payment->external_payment_id, 'paid' => true, 'status' => 'succeeded',
        'amount' => ['value' => '1990.00', 'currency' => 'RUB'],
    ]);
    app()->instance(PaymentGatewayInterface::class, $gateway);
    $this->actingAs($this->user)->post(route('billing.demo.confirm', $payment))
        ->assertRedirect(route('billing.index'))
        ->assertSessionHas('success', 'Демо-оплата подтверждена. Тариф активирован на 30 дней.');
    $active = $payment->fresh()->subscription;
    expect($active->plan)->toBe('pro')->and($active->leads_limit)->toBe(500)->and($active->leads_used)->toBe(0);
    $active->update(['leads_used' => 37]);
    $original = $active->fresh()->getAttributes();
    $paid = $payment->fresh()->getAttributes();
    $this->travel(2)->days();
    $this->post(route('billing.demo.confirm', $payment))
        ->assertRedirect(route('billing.index'))
        ->assertSessionHas('success', 'Этот платёж уже был подтверждён. Повторная активация не выполнялась.');
    expect($active->fresh()->getAttributes())->toBe($original)
        ->and($payment->fresh()->getAttributes())->toBe($paid)
        ->and($this->subscription->fresh()->status)->toBe('canceled');
    $this->assertDatabaseCount('subscriptions', 2);
    Http::assertNothingSent();
});

test('direct demo POST never reports activation when provider verification fails', function (array $invalid): void {
    $payment = pendingBillingPayment($this->workspace, 'demo');
    $gateway = Mockery::mock(PaymentGatewayInterface::class);
    $gateway->shouldReceive('fetch')->once()->with($payment->external_payment_id)->andReturn(array_replace_recursive([
        'id' => $payment->external_payment_id, 'paid' => true, 'status' => 'succeeded',
        'amount' => ['value' => '1990.00', 'currency' => 'RUB'],
    ], $invalid));
    app()->instance(PaymentGatewayInterface::class, $gateway);
    $this->actingAs($this->user)->post(route('billing.demo.confirm', $payment))
        ->assertRedirect(route('billing.index'))->assertSessionMissing('success')
        ->assertSessionHas('error', 'Оплата не подтверждена. Подписка не активирована.');
    assertBillingUnchanged($payment, $this->subscription);
    Http::assertNothingSent();
})->with([
    [['id' => 'wrong-id']], [['paid' => false]], [['status' => 'pending']],
    [['amount' => ['value' => '1.00']]], [['amount' => ['currency' => 'USD']]],
]);

test('demo status other than succeeded is verified before activation', function (string $status): void {
    $payment = pendingBillingPayment($this->workspace, 'demo');
    $payment->update(['status' => $status]);
    $this->actingAs($this->user)->get(route('billing.demo', $payment))
        ->assertInertia(fn (Assert $page): Assert => $page->where('canConfirm', true));
    $this->post(route('billing.demo.confirm', $payment))
        ->assertRedirect(route('billing.index'))
        ->assertSessionHas('success', 'Демо-оплата подтверждена. Тариф активирован на 30 дней.');
    expect($payment->fresh()->status)->toBe('succeeded')->and($payment->fresh()->subscription->leads_used)->toBe(0);
    $this->assertDatabaseCount('subscriptions', 2);
    Http::assertNothingSent();
})->with(['pending', 'canceled', 'waiting_for_capture']);

test('direct demo POST rejects foreign workspace production and other provider before gateway access', function (string $restriction): void {
    $payment = pendingBillingPayment($this->workspace, 'demo');
    if ($restriction === 'workspace') {
        $payment->update(['workspace_id' => $this->otherWorkspace->id]);
    } elseif ($restriction === 'production') {
        simulateBillingEnvironment('production');
        $this->withSession(['_token' => 'csrf'])->withHeader('X-CSRF-TOKEN', 'csrf');
    } else {
        $payment->update(['provider' => 'yookassa']);
    }
    $gateway = Mockery::mock(PaymentGatewayInterface::class);
    $gateway->shouldNotReceive('fetch', 'create');
    app()->instance(PaymentGatewayInterface::class, $gateway);
    $before = Payment::withoutGlobalScopes()->findOrFail($payment->id)->getAttributes();
    $this->actingAs($this->user)->post(route('billing.demo.confirm', $payment))->assertNotFound();
    expect(Payment::withoutGlobalScopes()->findOrFail($payment->id)->getAttributes())->toBe($before)
        ->and($this->subscription->fresh()->leads_used)->toBe(20)
        ->and($this->subscription->fresh()->status)->toBe('active')
        ->and($this->workspace->fresh()->plan)->toBe('free');
    $this->assertDatabaseCount('subscriptions', 1);
    Http::assertNothingSent();
})->with(['workspace', 'production', 'provider']);

test('production demo checkout is unavailable before creating any payment', function (): void {
    simulateBillingEnvironment('production');
    $this->actingAs($this->user)->get('/billing')->assertOk()->assertInertia(fn (Assert $page): Assert => $page->where('driver', null));
    $this->withSession(['_token' => 'billing-csrf'])->postJson('/billing/checkout', [
        '_token' => 'billing-csrf', 'plan' => 'pro', 'environment' => 'local', 'test' => false,
    ])->assertUnprocessable()->assertJsonValidationErrors('plan');
    expect(fn () => app(CreateSubscriptionPaymentAction::class)->execute($this->user, 'business'))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('payments', 0);
    Http::assertNothingSent();
});

test('production hides existing demo checkout and confirmation from its owner', function (): void {
    $payment = pendingBillingPayment($this->workspace, 'demo');
    simulateBillingEnvironment('production');
    $this->actingAs($this->user)->get(route('billing.demo', $payment))->assertNotFound();
    $this->withSession(['_token' => 'billing-csrf'])->post(route('billing.demo.confirm', $payment), [
        '_token' => 'billing-csrf',
    ])->assertNotFound();
    assertBillingUnchanged($payment, $this->subscription);
    Http::assertNothingSent();
});

test('production rejects even authenticated demo webhook deliveries before dispatch', function (): void {
    $payment = pendingBillingPayment($this->workspace, 'demo');
    simulateBillingEnvironment('production');
    Queue::fake();
    $this->withHeader('X-Billing-Webhook-Secret', 'test-secret')
        ->postJson('/api/webhooks/yookassa', ($this->event)($payment->external_payment_id))->assertForbidden();
    Queue::assertNothingPushed();
    assertBillingUnchanged($payment, $this->subscription);
    Http::assertNothingSent();
});

test('switching to production blocks previously prepared demo activations', function (string $entry): void {
    $payment = pendingBillingPayment($this->workspace, 'demo');
    $action = app(HandlePaymentWebhookAction::class);
    $job = new ProcessPaymentWebhookJob($payment->external_payment_id);
    simulateBillingEnvironment('production');
    if ($entry === 'job') {
        $job->handle($action);
    } else {
        $action->execute($payment->external_payment_id);
    }
    assertBillingUnchanged($payment, $this->subscription);
    Http::assertNothingSent();
})->with(['action', 'job']);

test('switching to YooKassa never verifies a stored demo payment', function (): void {
    $payment = pendingBillingPayment($this->workspace, 'demo');
    simulateBillingEnvironment('production');
    config(['services.billing.driver' => 'yookassa']);
    $this->postJson('/api/webhooks/yookassa', ($this->event)($payment->external_payment_id))->assertOk();
    Http::assertNothingSent();
    assertBillingUnchanged($payment, $this->subscription);
});

test('production rejects a missing or non-false test flag from YooKassa despite webhook claims', function (array $flag): void {
    simulateBillingEnvironment('production');
    $payment = pendingBillingPayment($this->workspace, 'yookassa');
    fakeYooKassaFetch($payment, $flag);
    $event = ($this->event)($payment->external_payment_id);
    $event['object']['test'] = false;
    $this->postJson('/api/webhooks/yookassa', $event)->assertOk();
    Http::assertSentCount(1);
    assertBillingUnchanged($payment, $this->subscription);
})->with([
    'test store' => [['test' => true]],
    'missing' => [[]],
    'null' => [['test' => null]],
    'integer zero' => [['test' => 0]],
    'string false' => [['test' => 'false']],
    'empty array' => [['test' => []]],
]);

test('YooKassa activation uses the fetched flag and stored workspace and tariff exactly once', function (string $environment, bool $test): void {
    simulateBillingEnvironment($environment);
    $payment = pendingBillingPayment($this->workspace, 'yookassa');
    fakeYooKassaFetch($payment, ['test' => $test]);
    $event = ($this->event)($payment->external_payment_id);
    $forged = ['workspace_id' => $this->otherWorkspace->id, 'plan' => 'business', 'leads_limit' => 99999];
    $event['object'] += ['test' => ! $test, 'amount' => ['value' => '1.00', 'currency' => 'USD'], 'metadata' => $forged];
    $this->postJson('/api/webhooks/yookassa', $event + $forged)->assertOk();
    $active = $payment->refresh()->subscription;
    expect($payment->status)->toBe('succeeded')->and($payment->paid_at)->not->toBeNull()
        ->and($active->workspace_id)->toBe($this->workspace->id)->and($active->plan)->toBe('pro')
        ->and($active->leads_limit)->toBe(500)->and($this->workspace->fresh()->plan)->toBe('pro')
        ->and($this->otherWorkspace->fresh()->plan)->toBe('free')->and($this->subscription->fresh()->status)->toBe('canceled');
    $active->update(['leads_used' => 12]);
    $this->postJson('/api/webhooks/yookassa', $event)->assertOk();
    $this->assertDatabaseCount('subscriptions', 2);
    expect($active->fresh()->leads_used)->toBe(12)->and($payment->fresh()->subscription_id)->toBe($active->id);
    Http::assertSentCount(1);
})->with([['production', false], ['local', true], ['testing', true]]);

test('a redirect with valid looking payment data cannot verify a live payment', function (): void {
    simulateBillingEnvironment('production');
    $payment = pendingBillingPayment($this->workspace, 'yookassa');
    fakeYooKassaFetch($payment, ['test' => false], 302);
    expect(fn () => app(HandlePaymentWebhookAction::class)->execute($payment->external_payment_id))
        ->toThrow(RuntimeException::class, 'Invalid payment gateway response.');
    Http::assertSentCount(1);
    assertBillingUnchanged($payment, $this->subscription);
});

test('a live payment still requires matching identity and confirmed payment', function (array $invalid): void {
    simulateBillingEnvironment('production');
    $payment = pendingBillingPayment($this->workspace, 'yookassa');
    fakeYooKassaFetch($payment, ['test' => false, ...$invalid]);
    app(HandlePaymentWebhookAction::class)->execute($payment->external_payment_id);
    Http::assertSentCount(1);
    assertBillingUnchanged($payment, $this->subscription);
})->with([
    'different payment' => [['id' => 'another-payment']],
    'pending' => [['status' => 'pending']],
    'not paid' => [['paid' => false]],
]);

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

test('billing distinguishes exhausted quota, expiration and no subscription within the workspace', function (): void {
    $this->freezeTime();
    $this->subscription->update(['starts_at' => now()->subDay(), 'leads_used' => 50, 'ends_at' => null]);
    $this->actingAs($this->user)->get('/billing')->assertInertia(fn (Assert $page): Assert => $page
        ->where('subscription.leads_used', 50)->where('subscription.ends_at', null)->where('expiredPeriod', null));

    $this->subscription->update(['ends_at' => now()]);
    $this->get('/billing')->assertInertia(fn (Assert $page): Assert => $page
        ->where('subscription', null)->where('expiredPeriod.plan', 'free')->where('expiredPeriod.ends_at', $this->subscription->fresh()->ends_at->toJSON()));

    $this->subscription->update(['workspace_id' => $this->otherWorkspace->id]);
    $this->get('/billing')->assertInertia(fn (Assert $page): Assert => $page
        ->where('subscription', null)->where('expiredPeriod', null));
    Http::assertNothingSent();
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

test('amount or currency mismatch cannot activate subscription', function (string $value, string $currency): void {
    simulateBillingEnvironment('production');
    $payment = pendingBillingPayment($this->workspace, 'yookassa');
    fakeYooKassaFetch($payment, ['test' => false, 'amount' => ['value' => $value, 'currency' => $currency]]);
    expect(fn () => app(HandlePaymentWebhookAction::class)->execute($payment->external_payment_id))
        ->toThrow(RuntimeException::class, 'Payment amount mismatch.');
    assertBillingUnchanged($payment, $this->subscription);
})->with([['1.00', 'RUB'], ['1990.00', 'USD']]);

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
