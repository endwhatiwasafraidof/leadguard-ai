<?php

declare(strict_types=1);

use App\Actions\Billing\ConfirmDemoPaymentAction;
use App\Actions\Billing\CreateSubscriptionPaymentAction;
use App\Actions\Billing\GetBillingPageAction;
use App\Actions\Billing\GetDemoPaymentAction;
use App\Actions\Telegram\GetTelegramIntegrationAction;
use App\Actions\Telegram\GetTelegramSettingsAction;
use App\Actions\Telegram\RegisterTelegramWebhookAction;
use App\Actions\Telegram\SaveTelegramIntegrationAction;
use App\Models\KnowledgeItem;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\TelegramIntegration;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

beforeEach(function (): void {
    config(['services.billing.driver' => 'demo']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);
    Queue::fake();
    $this->company = Workspace::create(['name' => 'A', 'slug' => 'permissions-a']);
    $this->owner = User::factory()->create(['workspace_id' => $this->company->id, 'role' => 'owner']);
    $this->member = User::factory()->create(['workspace_id' => $this->company->id, 'role' => 'member']);
    $this->unattached = User::factory()->create(['workspace_id' => null, 'role' => 'owner']);
    $this->payment = Payment::create([
        'workspace_id' => $this->company->id, 'provider' => 'demo', 'external_payment_id' => 'permissions-demo',
        'idempotency_key' => (string) Str::uuid(), 'amount' => 1990, 'currency' => 'RUB',
        'status' => 'pending', 'payload' => ['plan' => 'pro', 'leads_limit' => 500],
    ]);
    TelegramIntegration::create([
        'workspace_id' => $this->company->id, 'bot_token' => '123:TEST_TOKEN',
        'webhook_secret' => Str::random(48), 'manager_chat_id' => '123', 'is_active' => true,
    ]);
    Subscription::create([
        'workspace_id' => $this->company->id, 'plan' => 'free', 'status' => 'active',
        'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(30), 'leads_limit' => 50, 'leads_used' => 7,
    ]);
    $this->snapshot = fn (): array => collect(['workspaces', 'payments', 'subscriptions', 'telegram_integrations'])
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
});

test('protected HTTP operations deny unauthorized roles without side effects', function (string $role): void {
    if ($role !== 'guest') {
        $this->actingAs($this->{$role});
    }
    $before = ($this->snapshot)();
    foreach ([
        ['GET', '/integrations/telegram', []],
        ['POST', '/integrations/telegram', ['bot_token' => '456:REPLACED', 'is_active' => false]],
        ['POST', '/integrations/telegram/register-webhook', []],
        ['GET', '/billing', []],
        ['POST', '/billing/checkout', ['plan' => 'business']],
        ['GET', '/billing/demo-checkout/'.$this->payment->id, []],
        ['POST', '/billing/demo-checkout/'.$this->payment->id.'/confirm', []],
    ] as [$method, $url, $data]) {
        $this->json($method, $url, $data + ['role' => 'owner', 'workspace_id' => $this->company->id])
            ->assertStatus($role === 'guest' ? 401 : 403);
    }
    expect(($this->snapshot)())->toBe($before);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
})->with(['member', 'unattached', 'guest']);

test('user accepting Actions enforce owner permissions outside HTTP', function (string $role): void {
    $user = $this->{$role};
    $before = ($this->snapshot)();
    foreach ([
        fn () => app(GetTelegramIntegrationAction::class)->execute($user),
        fn () => app(GetTelegramSettingsAction::class)->execute($user),
        fn () => app(SaveTelegramIntegrationAction::class)->execute($user, ['is_active' => false]),
        fn () => app(RegisterTelegramWebhookAction::class)->execute($user),
        fn () => app(GetBillingPageAction::class)->execute($user),
        fn () => app(CreateSubscriptionPaymentAction::class)->execute($user, 'pro'),
        fn () => app(GetDemoPaymentAction::class)->execute($user, $this->payment),
        fn () => app(ConfirmDemoPaymentAction::class)->execute($user, $this->payment),
    ] as $call) {
        try {
            $call();
            $this->fail('Owner permission was not enforced.');
        } catch (HttpExceptionInterface $exception) {
            expect($exception->getStatusCode())->toBe(403);
        }
    }
    expect(($this->snapshot)())->toBe($before);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
})->with(['member', 'unattached']);

test('owner can manage their Telegram and billing but cannot access another company payment', function (): void {
    $this->actingAs($this->owner);
    $this->get('/integrations/telegram')->assertOk();
    $this->post('/integrations/telegram', ['bot_username' => 'owner_bot', 'is_active' => true])->assertSessionHasNoErrors();
    $this->post('/integrations/telegram/register-webhook')->assertRedirect();
    $this->get('/billing')->assertOk();
    $this->post('/billing/checkout', ['plan' => 'pro'])->assertRedirect();
    $this->get('/billing/demo-checkout/'.$this->payment->id)->assertOk();
    $this->post('/billing/demo-checkout/'.$this->payment->id.'/confirm')->assertSessionHas('success');
    expect($this->payment->fresh()->status)->toBe('succeeded');
    $other = Workspace::create(['name' => 'B', 'slug' => 'permissions-b']);
    $foreign = Payment::create([
        'workspace_id' => $other->id, 'idempotency_key' => (string) Str::uuid(),
        'provider' => 'demo', 'external_payment_id' => 'foreign-demo', 'amount' => 1990,
        'payload' => ['plan' => 'pro', 'leads_limit' => 500],
    ]);
    $this->get('/billing/demo-checkout/'.$foreign->id)->assertNotFound();
    $this->post('/billing/demo-checkout/'.$foreign->id.'/confirm')->assertNotFound();
    expect(Payment::withoutGlobalScopes()->findOrFail($foreign->id)->status)->toBe('pending');
});

test('member keeps leads messages status changes and knowledge CRUD within their company', function (): void {
    $lead = Lead::create(['workspace_id' => $this->company->id, 'external_chat_id' => 'permissions-chat']);
    Message::create(['workspace_id' => $this->company->id, 'lead_id' => $lead->id,
        'direction' => 'incoming', 'sender_type' => 'client', 'content' => 'Own conversation']);
    $this->actingAs($this->member)->get('/dashboard')->assertInertia(fn (Assert $page): Assert => $page
        ->where('leads.data.0.id', $lead->id)->where('leads.data.0.messages.0.content', 'Own conversation')->where('telegram', null));
    $this->patch('/leads/'.$lead->id.'/status', ['status' => 'qualified'])->assertSessionHasNoErrors();
    expect($lead->fresh()->status)->toBe('qualified');
    $data = ['title' => 'Member FAQ', 'content' => 'Company material', 'category' => 'faq', 'is_active' => true];
    $this->post('/knowledge-base', $data)->assertSessionHasNoErrors();
    $item = KnowledgeItem::firstOrFail();
    $this->get('/knowledge-base')->assertInertia(fn (Assert $page): Assert => $page->where('items.data.0.id', $item->id));
    $this->put('/knowledge-base/'.$item->id, [...$data, 'title' => 'Updated'])->assertSessionHasNoErrors();
    expect($item->fresh()->title)->toBe('Updated');
    $this->delete('/knowledge-base/'.$item->id)->assertSessionHasNoErrors();
    $this->assertModelMissing($item);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
});
