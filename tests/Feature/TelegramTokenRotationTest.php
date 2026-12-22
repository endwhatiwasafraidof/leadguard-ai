<?php

declare(strict_types=1);

use App\Actions\Leads\QualifyLeadAction;
use App\Actions\Telegram\SaveTelegramIntegrationAction;
use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\Subscription;
use App\Models\ManagerDelivery;
use App\Models\TelegramIntegration;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->company = Workspace::create(['name' => 'Rotation', 'slug' => 'rotation']);
    $this->owner = User::factory()->create(['workspace_id' => $this->company->id, 'role' => 'owner']);
    $this->path = '/integrations/telegram';
    $this->old = '123:old_fixture';
    $this->new = '123:new_fixture';
    $this->data = ['bot_token' => $this->new, 'is_active' => true, 'manager_chat_id' => '42'];
    $this->bot = ['ok' => true, 'result' => ['id' => 9876543210, 'is_bot' => true, 'first_name' => 'Test']];
    $this->endpoint = 'https://api.telegram.org/bot';
    $this->legacy = fn (): TelegramIntegration => TelegramIntegration::create([
        'workspace_id' => $this->company->id, 'bot_token' => $this->old,
        'webhook_secret' => str_repeat('x', 48), 'manager_chat_id' => '41', 'is_active' => true,
    ])->refresh();
});

test('verified ID survives rotation while independent webhook secrets and other workspaces stay intact', function (): void {
    $foreign = TelegramIntegration::create([
        'workspace_id' => Workspace::create(['name' => 'B', 'slug' => 'b'])->id,
        'bot_token' => '456:foreign', 'webhook_secret' => str_repeat('y', 48),
    ])->refresh();
    $original = $foreign->getAttributes();
    Http::fake([$this->endpoint.'123:*/getMe' => Http::response($this->bot)]);
    $this->actingAs($this->owner)->post($this->path, [...$this->data, 'bot_token' => $this->old,
        'workspace_id' => $foreign->workspace_id, 'bot_id' => 42])->assertSessionHasNoErrors();
    $integration = TelegramIntegration::sole();
    expect($integration->bot_id)->toBe(9876543210)->and($integration->config_version)->toBe(1);
    $this->post($this->path, $this->data)->assertSessionHasNoErrors()
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Токен обновлён'));
    $after = $integration->fresh();
    expect($after->config_version)->toBe(2)->and($after->bot_id)->toBe($integration->bot_id)
        ->and($after->bot_token)->toBe($this->new)->and($after->webhook_secret)->toBe($integration->webhook_secret)
        ->and($after->webhook_header_secret)->toBe($integration->webhook_header_secret)
        ->and($foreign->fresh()->getAttributes())->toEqual($original);
    $this->get($this->path)->assertDontSee($this->old)->assertDontSee($this->new);
    Http::assertSentCount(2);
});

test('legacy identity must come from the stored token even with identical usernames', function (bool $same): void {
    $integration = ($this->legacy)();
    $candidate = $this->bot;
    if (! $same) {
        $candidate['result']['id']++;
    }
    Http::fake([
        $this->endpoint.$this->old.'/getMe' => Http::response($this->bot),
        $this->endpoint.$this->new.'/getMe' => Http::response($candidate),
    ]);
    $response = $this->actingAs($this->owner)->post($this->path, [...$this->data, 'force' => true]);
    if ($same) {
        $response->assertSessionHasNoErrors();
        expect($integration->fresh()->bot_id)->toBe(9876543210)->and($integration->fresh()->bot_token)->toBe($this->new);
    } else {
        $response->assertSessionHasErrors(['bot_token' => 'Токен принадлежит другому боту. Нужен токен прежнего бота.']);
        expect($integration->fresh()->getAttributes())->toEqual($integration->getAttributes());
    }
    Http::assertSentCount(2);
})->with([true, false]);

test('revoked legacy credential cannot be replaced using candidate identity alone', function (): void {
    $integration = ($this->legacy)();
    Http::fake([$this->endpoint.$this->old.'/getMe' => Http::response(['ok' => false], 401)]);
    $this->actingAs($this->owner)->post($this->path, $this->data)->assertSessionHasErrors('bot_token');
    expect(session('errors')->first('bot_token'))->toContain('прежнего бота')
        ->and($integration->fresh()->getAttributes())->toEqual($integration->getAttributes());
    Http::assertSentCount(1);
});

test('identity failure does not expose credentials or change settings', function (int $status, array $result): void {
    $integration = ($this->legacy)();
    $integration->update(['bot_id' => 9876543210]);
    Log::spy();
    Queue::fake();
    $url = $this->endpoint.$this->new.'/getMe';
    Http::fake([$url => $status === 0 ? Http::failedConnection($url.' private-fragment')
        : Http::response(['ok' => $status === 200, 'description' => 'private-fragment', 'result' => $result], $status)]);
    $this->actingAs($this->owner)->from($this->path)->post($this->path, $this->data)
        ->assertSessionHasErrors('bot_token')->assertSessionMissing('_old_input.bot_token');
    $this->get($this->path)->assertDontSee($this->new)->assertDontSee($this->old)->assertDontSee('private-fragment');
    expect($integration->fresh()->getAttributes())->toEqual($integration->getAttributes());
    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('warning');
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('failed_jobs', 0);
})->with([
    'timeout' => [0, []], 'invalid' => [401, []], 'incomplete' => [200, ['id' => 9876543210]],
    'wrong type' => [200, ['id' => '9876543210', 'is_bot' => true, 'first_name' => 'Test']],
    'user' => [200, ['id' => 9876543210, 'is_bot' => false, 'first_name' => 'Test']],
    'different bot' => [200, ['id' => 100, 'is_bot' => true, 'first_name' => 'Test']],
]);

test('an overlapping save wins over a stale getMe result even within one second', function (bool $exists): void {
    if ($exists) {
        ($this->legacy)()->update(['bot_id' => 9876543210]);
    }
    $depth = DB::transactionLevel();
    Http::fake([
        $this->endpoint.$this->new.'/getMe' => function () use ($depth) {
            expect(DB::transactionLevel())->toBe($depth);
            app(SaveTelegramIntegrationAction::class)->execute($this->owner, [
                'bot_token' => '123:winner', 'manager_chat_id' => '99', 'is_active' => true,
            ]);

            return Http::response($this->bot);
        },
        $this->endpoint.'123:winner/getMe' => Http::response($this->bot),
    ]);
    $this->actingAs($this->owner)->post($this->path, $this->data)->assertSessionHasErrors('bot_token');
    expect(TelegramIntegration::sole()->bot_token)->toBe('123:winner')
        ->and(TelegramIntegration::sole()->manager_chat_id)->toBe('99');
})->with([true, false]);

test('a stale integration loaded by an update cannot send with the previous token', function (): void {
    Queue::fake();
    $integration = ($this->legacy)();
    Subscription::create(['workspace_id' => $this->company->id, 'status' => 'active', 'leads_limit' => 2, 'starts_at' => now()->subDay()]);
    Http::fake([
        $this->endpoint.'123:*/getMe' => Http::response($this->bot),
        $this->endpoint.$this->new.'/sendMessage' => Http::response(['ok' => true]),
    ]);
    $job = new ProcessTelegramUpdateJob($integration->id, ['message' => ['text' => 'hello']]);
    expect(serialize($job))->not->toContain($this->old, $this->new);
    app(SaveTelegramIntegrationAction::class)->execute($this->owner, $this->data);
    app(QualifyLeadAction::class)->execute($integration, [
        'external_chat_id' => '555', 'client_name' => 'Tester', 'telegram_username' => null,
    ], 'Телефон +7 999 123-45-67, бюджет 50000 руб.', '5');
    expect(ManagerDelivery::sole()->chat_id)->toBe('42');
    Http::assertSent(fn (Request $request): bool => $request->url() === $this->endpoint.$this->new.'/sendMessage');
});
