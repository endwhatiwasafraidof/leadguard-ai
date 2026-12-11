<?php

declare(strict_types=1);

use App\Actions\Leads\QualifyLeadAction;
use App\Contracts\LeadAnalyzerInterface;
use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\KnowledgeItem;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Subscription;
use App\Models\TelegramIntegration;
use App\Models\Workspace;
use App\Services\AI\DemoLeadAnalyzer;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->workspace = Workspace::create(['name' => 'Company A', 'slug' => 'company-a']);
    $this->integration = TelegramIntegration::create([
        'workspace_id' => $this->workspace->id, 'bot_token' => '123456:PRIVATE_TEST_TOKEN',
        'webhook_secret' => str_repeat('a', 48), 'manager_chat_id' => '999', 'is_active' => true,
    ]);
    $this->subscription = Subscription::create([
        'workspace_id' => $this->workspace->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(),
        'leads_limit' => 10, 'leads_used' => 0, 'status' => 'active',
    ]);
    $this->payload = ['update_id' => 100, 'message' => [
        'message_id' => 10, 'chat' => ['id' => 123],
        'from' => ['id' => 123, 'first_name' => 'Иван', 'last_name' => 'Иванов', 'username' => 'ivan', 'is_bot' => false],
        'text' => 'Нужна консультация. Телефон +7 999 123-45-67, бюджет 50000 руб.',
    ]];
    Http::preventStrayRequests();
    config(['services.telegram.queue_connection' => 'redis']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
});

test('unknown and inactive webhook secrets return 404 without dispatch', function (): void {
    Queue::fake();
    $this->postJson('/api/webhooks/telegram/wrong', $this->payload)->assertNotFound();
    $this->integration->update(['is_active' => false]);
    $this->postJson('/api/webhooks/telegram/'.$this->integration->webhook_secret, $this->payload)->assertNotFound();
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

test('valid webhook only queues payload on Redis even if default queue is sync', function (): void {
    Queue::fake();
    config(['queue.default' => 'sync']);
    $this->postJson('/api/webhooks/telegram/'.$this->integration->webhook_secret, $this->payload)
        ->assertOk()->assertExactJson(['ok' => true]);
    Queue::assertPushed(ProcessTelegramUpdateJob::class, fn (ProcessTelegramUpdateJob $job): bool => $job->integrationId === $this->integration->id && $job->payload === $this->payload && $job->connection === 'redis');
    Http::assertNothingSent();
    $this->assertDatabaseCount('leads', 0);
});

test('Telegram queue connection can be configured independently', function (): void {
    Queue::fake();
    config(['services.telegram.queue_connection' => 'database', 'queue.default' => 'redis']);
    $this->postJson('/api/webhooks/telegram/'.$this->integration->webhook_secret, $this->payload)->assertOk();
    Queue::assertPushed(ProcessTelegramUpdateJob::class, fn (ProcessTelegramUpdateJob $job): bool => $job->connection === 'database');
});

test('Telegram queue falls back to default connection', function (): void {
    config(['services.telegram.queue_connection' => null, 'queue.default' => 'database']);
    expect((new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->connection)->toBe('database');
});

test('incorrect optional Telegram secret header is rejected', function (): void {
    Queue::fake();
    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'wrong')
        ->postJson('/api/webhooks/telegram/'.$this->integration->webhook_secret, $this->payload)->assertForbidden();
    Queue::assertNothingPushed();
});

test('job qualifies hot lead with demo analyzer accounts quota and notifies owner', function (): void {
    KnowledgeItem::create(['workspace_id' => $this->workspace->id, 'title' => 'Консультация', 'content' => 'Стоимость консультации 5000 руб.', 'category' => 'pricing', 'is_active' => true]);
    expect(app(LeadAnalyzerInterface::class))->toBeInstanceOf(DemoLeadAnalyzer::class);
    (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class));
    $lead = Lead::firstOrFail();
    expect($lead->workspace_id)->toBe($this->workspace->id)->and($lead->external_chat_id)->toBe('123')
        ->and($lead->client_name)->toBe('Иван Иванов')->and($lead->telegram_username)->toBe('ivan')
        ->and($lead->phone)->toBe('+7 999 123-45-67')->and($lead->score)->toBe(75)
        ->and($lead->temperature)->toBe('hot')->and($lead->status)->toBe('handoff')
        ->and($lead->extracted_data['budget'])->toBe('50000 руб.')->and($lead->last_message_at)->not->toBeNull()
        ->and($this->subscription->fresh()->leads_used)->toBe(1)->and($this->integration->fresh()->last_webhook_at)->not->toBeNull();
    $this->assertDatabaseHas('messages', ['lead_id' => $lead->id, 'workspace_id' => $this->workspace->id, 'direction' => 'incoming', 'sender_type' => 'client', 'telegram_message_id' => '10']);
    $outgoing = Message::where('direction', 'outgoing')->firstOrFail();
    expect($outgoing->content)->toContain('Стоимость консультации')->and($outgoing->ai_metadata['delivered'])->toBeTrue();
    Http::assertSentCount(2);
    Http::assertSent(fn (ClientRequest $request): bool => $request['chat_id'] === '123' && $request['text'] === $outgoing->content);
    Http::assertSent(fn (ClientRequest $request): bool => $request['chat_id'] === '999'
        && str_contains($request['text'], 'Иван Иванов') && str_contains($request['text'], '75/100')
        && str_contains($request['text'], '50000 руб.') && str_contains($request['text'], '@ivan'));
});

test('duplicate updates do not rerun analysis spend quota or resend messages', function (): void {
    $job = new ProcessTelegramUpdateJob($this->integration->id, $this->payload);
    $job->handle(app(QualifyLeadAction::class));
    $this->mock(LeadAnalyzerInterface::class)->shouldNotReceive('analyze');
    $job->handle(app(QualifyLeadAction::class));
    $this->assertDatabaseCount('leads', 1);
    $this->assertDatabaseCount('messages', 2);
    expect($this->subscription->fresh()->leads_used)->toBe(1);
    Http::assertSentCount(2);
});

test('later messages do not consume another lead or repeat handoff notification', function (): void {
    (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class));
    $this->subscription->update(['leads_used' => 10]);
    $this->payload['message']['message_id'] = 11;
    (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class));
    expect($this->subscription->fresh()->leads_used)->toBe(10)->and(Lead::firstOrFail()->status)->toBe('handoff');
    $this->assertDatabaseCount('messages', 4);
    Http::assertSentCount(3);
});

test('quota exhaustion missing or expired subscription prevents AI and uncharged lead creation', function (string $state): void {
    match ($state) {
        'exhausted' => $this->subscription->update(['leads_used' => 10]),
        'expired' => $this->subscription->update(['ends_at' => now()->subMinute()]),
        'missing' => $this->subscription->delete(),
    };
    $this->mock(LeadAnalyzerInterface::class)->shouldNotReceive('analyze');
    $job = new ProcessTelegramUpdateJob($this->integration->id, $this->payload);
    $job->handle(app(QualifyLeadAction::class));
    $this->payload['message']['message_id'] = 11;
    (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class));
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('messages', 0);
    Http::assertNothingSent();
})->with(['exhausted', 'expired', 'missing']);

test('job ignores unsupported malformed and bot messages', function (): void {
    $this->mock(LeadAnalyzerInterface::class)->shouldNotReceive('analyze');
    foreach ([[], ['callback_query' => []], ['message' => ['photo' => []]], ['message' => ['text' => 'Hello', 'chat' => 'bad']],
        ['message' => [...$this->payload['message'], 'from' => ['is_bot' => true]]]] as $payload) {
        (new ProcessTelegramUpdateJob($this->integration->id, $payload))->handle(app(QualifyLeadAction::class));
    }
    $this->assertDatabaseCount('leads', 0);
    Http::assertNothingSent();
});

test('deleted or disabled integration is ignored by worker', function (): void {
    $this->integration->update(['is_active' => false]);
    $job = new ProcessTelegramUpdateJob($this->integration->id, $this->payload);
    $job->handle(app(QualifyLeadAction::class));
    $this->integration->delete();
    $job->handle(app(QualifyLeadAction::class));
    $this->assertDatabaseCount('leads', 0);
    Http::assertNothingSent();
});

test('analyzer receives only active tenant knowledge and last fifteen chronological messages', function (): void {
    $other = Workspace::create(['name' => 'B', 'slug' => 'b']);
    $lead = Lead::create(['workspace_id' => $this->workspace->id, 'external_chat_id' => '123']);
    $foreign = Lead::create(['workspace_id' => $other->id, 'external_chat_id' => '123', 'score' => 99]);
    KnowledgeItem::create(['workspace_id' => $other->id, 'title' => 'Private', 'content' => 'Secret']);
    KnowledgeItem::create(['workspace_id' => $this->workspace->id, 'title' => 'Inactive', 'content' => 'Hidden', 'is_active' => false]);
    $active = KnowledgeItem::create(['workspace_id' => $this->workspace->id, 'title' => 'Active', 'content' => 'Public', 'is_active' => true]);
    foreach (range(1, 20) as $index) {
        Message::create(['workspace_id' => $this->workspace->id, 'lead_id' => $lead->id, 'direction' => 'incoming', 'sender_type' => 'client', 'content' => 'History '.$index]);
    }
    Message::create(['workspace_id' => $other->id, 'lead_id' => $lead->id, 'direction' => 'incoming', 'sender_type' => 'client', 'content' => 'Private']);
    $demo = new DemoLeadAnalyzer;
    $this->mock(LeadAnalyzerInterface::class)->shouldReceive('analyze')->once()
        ->withArgs(function (Lead $actual, string $text, Collection $knowledge, Collection $history) use ($lead, $active): bool {
            expect($actual->id)->toBe($lead->id)->and($knowledge->pluck('id')->all())->toBe([$active->id])
                ->and($history)->toHaveCount(15)->and($history->first()->content)->toBe('History 7')
                ->and($history->last()->content)->toBe($text);

            return true;
        })->andReturnUsing(fn (Lead $lead, string $text, Collection $knowledge, Collection $history) => $demo->analyze($lead, $text, $knowledge, $history));
    $payload = [...$this->payload, 'workspace_id' => $other->id];
    (new ProcessTelegramUpdateJob($this->integration->id, $payload))->handle(app(QualifyLeadAction::class));
    expect($foreign->fresh()->score)->toBe(99)->and($this->subscription->fresh()->leads_used)->toBe(0);
});

test('analyzer failure rolls back quota lead and messages', function (): void {
    $this->mock(LeadAnalyzerInterface::class)->shouldReceive('analyze')->once()->andThrow(new RuntimeException('AI unavailable'));
    expect(fn () => (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class)))->toThrow(RuntimeException::class);
    expect($this->subscription->fresh()->leads_used)->toBe(0);
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('messages', 0);
    Http::assertNothingSent();
});

test('failed owner delivery retries saved result without repeating client response or AI', function (): void {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => true])->push(['ok' => false], 500)->push(['ok' => true])]);
    $job = new ProcessTelegramUpdateJob($this->integration->id, $this->payload);
    expect(fn () => $job->handle(app(QualifyLeadAction::class)))->toThrow(RuntimeException::class);
    expect(Lead::firstOrFail()->status)->toBe('qualified');
    $this->mock(LeadAnalyzerInterface::class)->shouldNotReceive('analyze');
    $job->handle(app(QualifyLeadAction::class));
    expect(Lead::firstOrFail()->status)->toBe('handoff')->and($this->subscription->fresh()->leads_used)->toBe(1);
    $this->assertDatabaseCount('messages', 2);
    Http::assertSentCount(3);
});

test('Telegram service sanitizes connection and API errors in logs', function (): void {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Log::spy();
    Http::fake(['api.telegram.org/*' => Http::failedConnection('https://api.telegram.org/botPRIVATE_TOKEN/sendMessage')]);
    expect(app(TelegramBotService::class)->sendMessage('PRIVATE_TOKEN', '123', 'Private conversation'))->toBeFalse();
    Log::shouldHaveReceived('warning')->once()->with('Telegram API connection failed.', ['method' => 'sendMessage']);
});

test('failed client delivery retries persisted response without another AI call', function (): void {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => false], 500)->push(['ok' => true])->push(['ok' => true])]);
    $job = new ProcessTelegramUpdateJob($this->integration->id, $this->payload);
    expect(fn () => $job->handle(app(QualifyLeadAction::class)))->toThrow(RuntimeException::class);
    expect(Message::where('direction', 'outgoing')->firstOrFail()->ai_metadata['delivered'])->toBeFalse();
    $this->mock(LeadAnalyzerInterface::class)->shouldNotReceive('analyze');
    $job->handle(app(QualifyLeadAction::class));
    expect($this->subscription->fresh()->leads_used)->toBe(1)->and(Lead::firstOrFail()->status)->toBe('handoff');
    $this->assertDatabaseCount('messages', 2);
    Http::assertSentCount(3);
});

test('hot lead without manager receives reply and stays qualified', function (): void {
    $this->integration->update(['manager_chat_id' => null]);
    (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class));
    expect(Lead::firstOrFail()->status)->toBe('qualified');
    Http::assertSentCount(1);
});

test('spam receives a reply without notifying manager', function (): void {
    $this->payload['message']['text'] = 'Реклама казино';
    (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class));
    expect(Lead::firstOrFail()->temperature)->toBe('spam')->and(Lead::firstOrFail()->status)->toBe('closed');
    Http::assertSentCount(1);
});
