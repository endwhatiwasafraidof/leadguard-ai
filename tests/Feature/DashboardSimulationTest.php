<?php

declare(strict_types=1);

use App\Models\Lead;
use App\Models\Message;
use App\Models\Subscription;
use App\Models\TelegramIntegration;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->workspace = Workspace::create(['name' => 'A', 'slug' => 'a']);
    $this->otherWorkspace = Workspace::create(['name' => 'B', 'slug' => 'b']);
    $this->owner = User::factory()->create(['workspace_id' => $this->workspace->id, 'role' => 'owner']);
    $this->integration = TelegramIntegration::create(['workspace_id' => $this->workspace->id, 'bot_token' => '123:demo', 'webhook_secret' => str_repeat('a', 48), 'is_active' => true]);
    TelegramIntegration::create(['workspace_id' => $this->otherWorkspace->id, 'bot_token' => '456:private', 'webhook_secret' => str_repeat('b', 48), 'is_active' => true]);
    $this->subscription = Subscription::create(['workspace_id' => $this->workspace->id, 'plan' => 'free', 'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(30), 'leads_limit' => 50, 'leads_used' => 0]);
    Queue::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
});

test('owner can synchronously qualify a simulated lead without queue or Telegram sends', function (): void {
    $this->actingAs($this->owner)->postJson('/dashboard/simulate-webhook', [
        'text' => 'Срочно нужен лендинг, бюджет 80 тыс, телефон +7 999 123-45-67',
        'workspace_id' => $this->otherWorkspace->id, 'integration_id' => 2,
    ])->assertOk()->assertJsonStructure(['lead_id', 'message']);
    $lead = Lead::firstOrFail();
    expect($lead->workspace_id)->toBe($this->workspace->id)->and($lead->telegram_integration_id)->toBe($this->integration->id)
        ->and($lead->temperature)->toBe('hot')->and($lead->phone)->toBe('+7 999 123-45-67')
        ->and($this->subscription->fresh()->leads_used)->toBe(1);
    $this->assertDatabaseCount('messages', 2);
    $outgoing = Message::where('direction', 'outgoing')->firstOrFail();
    expect($outgoing->ai_metadata['simulation'])->toBeTrue()->and($outgoing->ai_metadata['delivered'])->toBeFalse();
    Http::assertNothingSent();
    Queue::assertNothingPushed();
    $this->get('/dashboard')->assertDontSee($this->integration->webhook_header_secret)
        ->assertDontSee($this->integration->webhook_secret)
        ->assertInertia(fn (Assert $page): Assert => $page->has('telegram', 2)->where('telegram.active', true)
            ->missing('telegram.webhook_url')->missing('telegram.webhook_header_secret'));
});

test('simulation rejects absent inactive integration and exhausted quota', function (): void {
    $this->actingAs($this->owner);
    $this->integration->update(['is_active' => false]);
    $this->postJson('/dashboard/simulate-webhook', ['text' => 'Тест'])->assertUnprocessable();
    $this->integration->update(['is_active' => true]);
    $this->subscription->update(['leads_used' => 50]);
    $this->postJson('/dashboard/simulate-webhook', ['text' => 'Тест'])->assertUnprocessable();
    $this->integration->delete();
    $this->postJson('/dashboard/simulate-webhook', ['text' => 'Тест'])->assertUnprocessable();
    $this->assertDatabaseCount('leads', 0);
});

test('foreign workspace integration cannot be used for simulation', function (): void {
    $this->integration->delete();
    $this->actingAs($this->owner)->postJson('/dashboard/simulate-webhook', ['text' => 'Тест', 'workspace_id' => $this->otherWorkspace->id])->assertUnprocessable();
    $this->assertDatabaseCount('leads', 0);
});

test('simulation validates text', function (): void {
    $this->actingAs($this->owner)->postJson('/dashboard/simulate-webhook', ['text' => ''])->assertUnprocessable();
    $this->postJson('/dashboard/simulate-webhook', ['text' => str_repeat('a', 4097)])->assertUnprocessable();
    $this->assertDatabaseCount('leads', 0);
});

test('non owners and users without workspace cannot simulate', function (): void {
    $member = User::factory()->create(['workspace_id' => $this->workspace->id, 'role' => 'member']);
    $this->actingAs($member)->postJson('/dashboard/simulate-webhook', ['text' => 'Тест'])->assertForbidden();
    $this->get('/dashboard')->assertInertia(fn (Assert $page): Assert => $page->where('telegram', null));
    $this->actingAs(User::factory()->create(['workspace_id' => null]))->postJson('/dashboard/simulate-webhook', ['text' => 'Тест'])->assertForbidden();
    $this->assertDatabaseCount('leads', 0);
});

test('guests cannot simulate', function (): void {
    $this->postJson('/dashboard/simulate-webhook', ['text' => 'Тест'])->assertUnauthorized();
});
