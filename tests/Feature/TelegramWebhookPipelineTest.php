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
use App\Models\User;
use App\Models\Workspace;
use App\Services\AI\DemoLeadAnalyzer;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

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
    config(['services.telegram.queue_connection' => 'sync']);
    $this->webhookUrl = '/api/webhooks/telegram/'.$this->integration->webhook_secret;
    $this->webhookHeaders = ['X-Telegram-Bot-Api-Secret-Token' => $this->integration->webhook_header_secret];
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1, 'chat' => ['id' => 999]]])]);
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
    config(['queue.default' => 'sync', 'services.telegram.queue_connection' => 'redis']);
    $incoming = $this->payload;
    $incoming['workspace_id'] = $incoming['integration_id'] = 9999;
    $incoming['message']['chat'] = ['id' => -4_503_599_627_370_495, 'type' => 'supergroup'];
    $incoming['message']['from']['id'] = 4_503_599_627_370_495;
    $incoming['message']['from']['language_code'] = 'ru';
    $incoming['message']['text'] = '  '.str_repeat('🌍', 4092).'  ';
    $this->postJson('/api/webhooks/telegram/'.$this->integration->webhook_secret, $incoming, [
        'X-Telegram-Bot-Api-Secret-Token' => $this->integration->webhook_header_secret,
    ])
        ->assertOk()->assertExactJson(['ok' => true]);
    Queue::assertPushed(ProcessTelegramUpdateJob::class, fn (ProcessTelegramUpdateJob $job): bool =>
        $job->integrationId === $this->integration->id && $job->connection === 'redis' && $job->payload === ['message' => [
            'message_id' => 10, 'chat' => ['id' => -4_503_599_627_370_495],
            'from' => ['first_name' => 'Иван', 'is_bot' => false, 'last_name' => 'Иванов', 'username' => 'ivan'],
            'text' => $incoming['message']['text'],
        ]]);
    Http::assertNothingSent();
    $this->assertDatabaseCount('leads', 0);
});

test('Telegram queue connection can be configured independently', function (): void {
    Queue::fake();
    config(['services.telegram.queue_connection' => 'database', 'queue.default' => 'redis']);
    $this->postJson('/api/webhooks/telegram/'.$this->integration->webhook_secret, $this->payload, [
        'X-Telegram-Bot-Api-Secret-Token' => $this->integration->webhook_header_secret,
    ])->assertOk();
    Queue::assertPushed(ProcessTelegramUpdateJob::class, fn (ProcessTelegramUpdateJob $job): bool => $job->connection === 'database');
});

test('Telegram queue falls back to default connection', function (): void {
    config(['services.telegram.queue_connection' => null, 'queue.default' => 'database']);
    expect((new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->connection)->toBe('database');
});

test('unauthenticated Telegram updates have no side effects', function (string $scenario): void {
    Queue::fake();
    $other = Workspace::create(['name' => 'Company B', 'slug' => 'company-b']);
    $otherIntegration = TelegramIntegration::create([
        'workspace_id' => $other->id, 'bot_token' => '987:test', 'webhook_secret' => str_repeat('b', 48),
    ]);
    $valid = $this->integration->webhook_header_secret;
    if ($scenario === 'legacy') {
        $this->integration->webhook_header_secret = null;
        $this->integration->save();
    }

    $header = match ($scenario) {
        'absent' => null,
        'empty' => '',
        'wrong' => 'incorrect',
        'URL identifier' => $this->integration->webhook_secret,
        'other workspace' => $otherIntegration->webhook_header_secret,
        'duplicate' => [$valid, $valid],
        'legacy' => $valid,
    };
    $headers = $header === null ? [] : ['X-Telegram-Bot-Api-Secret-Token' => $header];
    $this->postJson('/api/webhooks/telegram/'.$this->integration->webhook_secret, $this->payload, $headers)
        ->assertForbidden()->assertExactJson(['ok' => false]);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('messages', 0);
    expect($this->subscription->fresh()->leads_used)->toBe(0)
        ->and($this->integration->fresh()->last_webhook_at)->toBeNull()
        ->and($this->integration->fresh()->webhook_header_secret)->toBe($scenario === 'legacy' ? null : $valid);
})->with(['absent', 'empty', 'wrong', 'URL identifier', 'other workspace', 'duplicate', 'legacy']);

test('raw body errors have bounded opaque responses and never enqueue', function (string $body, string $mime, int $status): void {
    Queue::fake();
    $this->call('POST', $this->webhookUrl, [], [], [], [
        'CONTENT_TYPE' => $mime, 'HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN' => $this->integration->webhook_header_secret,
    ], $body)->assertStatus($status)->assertExactJson(['ok' => false]);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('messages', 0);
    expect($this->integration->fresh()->last_webhook_at)->toBeNull()->and($this->subscription->fresh()->leads_used)->toBe(0);
})->with([
    'MIME' => ['{}', 'text/json', 415],
    'broken JSON' => ['{"message":"private",', 'application/json', 400],
    'invalid UTF-8' => ["{\"update_id\":1,\"callback_query\":{\"data\":\"\xff\"}}", 'application/json', 400],
    'too deep' => ['{"update_id":1,"callback_query":{"id":"x"},"extra":'.str_repeat('[', 33).'1'.str_repeat(']', 33).'}', 'application/json', 400],
    'top-level list' => ['[{"update_id":1}]', 'application/json', 400],
    'top-level scalar' => ['true', 'application/json', 400],
    'empty envelope' => ['{}', 'application/json', 400],
    'missing update type' => ['{"update_id":1}', 'application/json', 400],
    'malformed callback envelope' => ['{"update_id":1,"callback_query":[]}', 'application/json', 400],
]);

test('size guard uses actual bytes and runs before authentication', function (?string $declared): void {
    Queue::fake();
    config(['services.telegram.max_body_bytes' => 80]);
    $server = ['CONTENT_TYPE' => 'application/json'];
    if ($declared !== null) {
        $server['CONTENT_LENGTH'] = $declared;
    }
    $this->call('POST', $this->webhookUrl, [], [], [], $server, str_repeat('я', 41))
        ->assertStatus(413)->assertExactJson(['ok' => false]);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
})->with([[null], ['1']]);

test('malformed text messages are rejected before the queue', function (string $key, mixed $value): void {
    Queue::fake();
    $update = $this->payload;
    data_set($update, $key, $value);
    $this->postJson($this->webhookUrl, $update, $this->webhookHeaders)->assertBadRequest()->assertExactJson(['ok' => false]);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('messages', 0);
    expect($this->subscription->fresh()->leads_used)->toBe(0);
    Http::assertNothingSent();
})->with([
    ['update_id', '100'], ['update_id', -1], ['message', []], ['message.message_id', null],
    ['message.chat', 'private'], ['message.chat.id', '123'], ['message.chat.id', 4_503_599_627_370_496],
    ['message.from', null], ['message.from.id', 1.5], ['message.from.is_bot', 'false'],
    ['message.from.first_name', null], ['message.from.last_name', str_repeat('я', 255)],
    ['message.from.username', str_repeat('x', 256)], ['message.text', ['text']],
    ['message.text', str_repeat('🌍', 4097)], ['message.text', " \t"],
]);

test('unsupported updates and bot messages are acknowledged without qualification', function (string $kind): void {
    Queue::fake();
    $update = $this->payload;
    switch ($kind) {
        case 'callback':
            $update['callback_query'] = ['id' => 'x', 'from' => $update['message']['from'], 'chat_instance' => 'c', 'data' => 'open'];
            unset($update['message']);
            break;
        case 'photo':
            unset($update['message']['text']);
            $update['message']['photo'] = [['file_id' => 'x', 'file_unique_id' => 'y', 'width' => 100, 'height' => 100]];
            break;
        case 'bot':
            $update['message']['from']['is_bot'] = true;
            break;
        case 'scheduled':
            $update['message']['message_id'] = 0;
            break;
    }
    $this->postJson($this->webhookUrl, $update, $this->webhookHeaders)->assertOk()->assertExactJson(['ok' => true]);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('messages', 0);
    expect($this->subscription->fresh()->leads_used)->toBe(0);
})->with(['callback', 'photo', 'bot', 'scheduled']);

test('integration and chat limits recover independently using the cache clock', function (bool $limitChat): void {
    $this->freezeSecond();
    Queue::fake();
    config(['services.telegram.integration_per_minute' => $limitChat ? 10 : 1, 'services.telegram.chat_per_minute' => 1]);
    $this->call('POST', $this->webhookUrl, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{private')
        ->assertForbidden()->assertExactJson(['ok' => false]);
    $this->postJson($this->webhookUrl, $this->payload, ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])
        ->assertForbidden();
    $update = $this->payload;
    $this->postJson($this->webhookUrl, $update, $this->webhookHeaders)->assertOk();
    if (! $limitChat) {
        $update['message']['chat']['id']++;
    }
    $this->travel(15)->seconds();
    $this->postJson($this->webhookUrl, $update, $this->webhookHeaders)->assertTooManyRequests()->assertHeader('Retry-After', '45');
    Queue::assertPushed(ProcessTelegramUpdateJob::class, 1);
    if ($limitChat) {
        $newChat = $update;
        $newChat['message']['chat']['id']++;
        $this->postJson($this->webhookUrl, $newChat, $this->webhookHeaders)->assertOk();
    }
    $other = Workspace::create(['name' => 'B', 'slug' => 'b']);
    $integration = TelegramIntegration::create([
        'workspace_id' => $other->id, 'bot_token' => '999:test', 'webhook_secret' => str_repeat('b', 48), 'is_active' => true,
    ]);
    $this->postJson('/api/webhooks/telegram/'.$integration->webhook_secret, $update, [
        'X-Telegram-Bot-Api-Secret-Token' => $integration->webhook_header_secret,
    ])->assertOk();
    $this->travel(46)->seconds();
    $this->postJson($this->webhookUrl, $update, $this->webhookHeaders)->assertOk();
    Queue::assertPushed(ProcessTelegramUpdateJob::class, $limitChat ? 4 : 3);
    Http::assertNothingSent();
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('messages', 0);
    expect($this->subscription->fresh()->leads_used)->toBe(0);
})->with(['per chat' => true, 'per integration' => false]);

test('a queue failure is opaque and the same delivery can be retried', function (): void {
    Queue::fake();
    $dispatcher = Bus::getFacadeRoot();
    Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('internal queue error'));
    $this->postJson($this->webhookUrl, $this->payload, $this->webhookHeaders)
        ->assertServiceUnavailable()->assertExactJson(['ok' => false]);
    Queue::assertNothingPushed();
    Bus::swap($dispatcher);
    $this->postJson($this->webhookUrl, $this->payload, $this->webhookHeaders)->assertOk();
    Queue::assertPushed(ProcessTelegramUpdateJob::class, 1);
    Http::assertNothingSent();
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

test('an intervening qualification cannot replace the owner card or be reverted by delivery', function (): void {
    $originalSummary = null;
    Event::listen(TransactionCommitted::class, function () use (&$originalSummary): void {
        if ($originalSummary !== null) {
            return;
        }
        $lead = Lead::sole();
        $originalSummary = $lead->ai_summary;
        $lead->update([
            'client_name' => 'Другой контакт', 'phone' => '+12025550123', 'telegram_username' => 'updated',
            'score' => 9, 'temperature' => 'cold', 'ai_summary' => 'Новый запрос', 'extracted_data' => ['budget' => 100],
        ]);
    });

    (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class));

    $outgoing = Message::where('direction', 'outgoing')->sole();
    $card = implode("\n", [
        '🔥 Горячий лид', 'Имя: Иван Иванов', 'Телефон: +7 999 123-45-67', 'Username: @ivan',
        'Бюджет: 50000 руб.', 'Скоринг: 75/100', 'Резюме: '.$originalSummary,
    ]);
    expect($outgoing->ai_metadata['incoming_message_id'])->toBe(Message::where('direction', 'incoming')->sole()->id)
        ->and($outgoing->ai_metadata['owner_alert'])->toBe([
            'integration_id' => $this->integration->id, 'chat_id' => '999', 'text' => $card,
        ]);
    Http::assertSent(fn (ClientRequest $request): bool => $request['chat_id'] === '999' && $request['text'] === $card);
    $current = Lead::sole();
    expect($current->score)->toBe(9)->and($current->temperature)->toBe('cold')
        ->and($current->ai_summary)->toBe('Новый запрос')->and($current->phone)->toBe('+12025550123')
        ->and($current->extracted_data['budget'])->toBe(100)->and($current->status)->toBe('handoff');
});

test('owner alert metadata is private in message serialization and dashboard props', function (): void {
    (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class));
    $outgoing = Message::where('direction', 'outgoing')->sole();
    expect($outgoing->ai_metadata['owner_alert']['chat_id'])->toBe('999')
        ->and($outgoing->toArray())->not->toHaveKey('ai_metadata');

    $member = User::factory()->create(['workspace_id' => $this->workspace->id, 'role' => 'member']);
    $this->actingAs($member)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('leads.data.0.messages.1.content', $outgoing->content)
        ->missing('leads.data.0.messages.1.ai_metadata'));
});

test('failed owner delivery retries saved result without repeating client response or AI', function (): void {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => true])
        ->push(['ok' => false, 'error_code' => 429], 429)
        ->push(['ok' => true, 'result' => ['message_id' => 2, 'chat' => ['id' => 999]]])]);
    $job = new ProcessTelegramUpdateJob($this->integration->id, $this->payload);
    $job->handle(app(QualifyLeadAction::class));
    expect(Lead::firstOrFail()->status)->toBe('qualified');
    $outgoing = Message::where('direction', 'outgoing')->sole();
    $alert = $outgoing->ai_metadata['owner_alert'];
    Lead::sole()->update(['score' => 9, 'phone' => null, 'ai_summary' => 'Позднее сообщение']);
    $this->integration->update(['manager_chat_id' => '888']);
    $this->mock(LeadAnalyzerInterface::class)->shouldNotReceive('analyze');
    $job->handle(app(QualifyLeadAction::class));
    Http::assertSentCount(2);
    $this->travel(11)->seconds();
    $this->artisan('telegram:recover-deliveries')->assertSuccessful();
    expect(Lead::firstOrFail()->status)->toBe('handoff')->and($this->subscription->fresh()->leads_used)->toBe(1);
    expect($outgoing->fresh()->ai_metadata['owner_alert'])->toBe($alert)
        ->and(Lead::sole()->score)->toBe(9);
    $attempts = Http::recorded()->map(fn (array $pair): array => $pair[0]->data())->all();
    expect($attempts[1])->toBe(['chat_id' => '999', 'text' => $alert['text']])
        ->and($attempts[2])->toBe($attempts[1]);
    $this->assertDatabaseCount('messages', 2);
    Http::assertSentCount(3);
});

test('legacy messages keep their saved reply but never reconstruct a missing owner card', function (bool $delivered): void {
    $lead = Lead::create([
        'workspace_id' => $this->workspace->id, 'telegram_integration_id' => $this->integration->id,
        'external_chat_id' => '123', 'status' => 'qualified', 'score' => 9, 'ai_summary' => 'Новый запрос',
    ]);
    $this->subscription->update(['leads_used' => 1]);
    $incoming = $lead->messages()->create([
        'workspace_id' => $this->workspace->id, 'direction' => 'incoming', 'sender_type' => 'client',
        'content' => 'Первый запрос', 'telegram_message_id' => '10',
    ]);
    $outgoing = $lead->messages()->create([
        'workspace_id' => $this->workspace->id, 'direction' => 'outgoing', 'sender_type' => 'ai',
        'content' => 'Сохранённый ответ', 'ai_metadata' => [
            'incoming_message_id' => $incoming->id, 'notify_owner' => true, 'delivered' => $delivered,
        ],
    ]);
    Log::spy();
    $this->mock(LeadAnalyzerInterface::class)->shouldNotReceive('analyze');
    (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class));

    Http::assertSentCount($delivered ? 0 : 1);
    if (! $delivered) {
        Http::assertSent(fn (ClientRequest $request): bool => $request['chat_id'] === '123' && $request['text'] === $outgoing->content);
    }
    Log::shouldHaveReceived('warning')->once()->with('Skipped Telegram owner alert without a delivery record.', ['message_id' => $outgoing->id]);
    expect($lead->fresh()->status)->toBe('qualified')->and($this->subscription->fresh()->leads_used)->toBe(1)
        ->and($outgoing->fresh()->ai_metadata['delivered'])->toBeTrue();
    $this->assertDatabaseCount('messages', 2);
})->with([true, false]);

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
    Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => false], 500)->push(['ok' => true])->push(['ok' => true, 'result' => ['message_id' => 1, 'chat' => ['id' => 999]]])]);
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
    $job = new ProcessTelegramUpdateJob($this->integration->id, $this->payload);
    $job->handle(app(QualifyLeadAction::class));
    $this->integration->update(['manager_chat_id' => '999']);
    $this->mock(LeadAnalyzerInterface::class)->shouldNotReceive('analyze');
    $job->handle(app(QualifyLeadAction::class));
    expect(Lead::firstOrFail()->status)->toBe('qualified');
    Http::assertSentCount(1);
});

test('an owner card cannot be replayed through a different integration', function (): void {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => true])->push(['ok' => false, 'error_code' => 429], 429)]);
    $job = new ProcessTelegramUpdateJob($this->integration->id, $this->payload);
    $job->handle(app(QualifyLeadAction::class));

    $this->integration->delete();
    $new = TelegramIntegration::create([
        'workspace_id' => $this->workspace->id, 'bot_token' => 'replacement',
        'webhook_secret' => str_repeat('b', 48), 'manager_chat_id' => '888', 'is_active' => true,
    ]);
    $this->mock(LeadAnalyzerInterface::class)->shouldNotReceive('analyze');
    (new ProcessTelegramUpdateJob($new->id, $this->payload))->handle(app(QualifyLeadAction::class));
    $this->travel(11)->seconds();
    $this->artisan('telegram:recover-deliveries')->assertSuccessful();
    $this->assertDatabaseHas('manager_deliveries', ['status' => 'skipped', 'error_code' => 'integration_unavailable']);
    expect(Lead::sole()->status)->toBe('qualified')->and($this->subscription->fresh()->leads_used)->toBe(1);
    Http::assertSentCount(2);
});

test('spam receives a reply without notifying manager', function (): void {
    $this->payload['message']['text'] = 'Реклама казино';
    (new ProcessTelegramUpdateJob($this->integration->id, $this->payload))->handle(app(QualifyLeadAction::class));
    expect(Lead::firstOrFail()->temperature)->toBe('spam')->and(Lead::firstOrFail()->status)->toBe('closed');
    Http::assertSentCount(1);
});
