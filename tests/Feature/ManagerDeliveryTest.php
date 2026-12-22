<?php

declare(strict_types=1);

use App\Actions\Leads\QualifyLeadAction;
use App\Actions\Telegram\DeliverManagerAlertAction;
use App\Actions\Telegram\FinishManagerDeliveryAction;
use App\Contracts\LeadAnalyzerInterface;
use App\DTOs\ManagerSendResult;
use App\Jobs\DeliverManagerAlertJob;
use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\Lead;
use App\Models\ManagerDelivery;
use App\Models\ManagerDeliveryAttempt;
use App\Models\Message;
use App\Models\Subscription;
use App\Models\TelegramIntegration;
use App\Models\User;
use App\Models\Workspace;
use GuzzleHttp\Exception\ResponseException;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    $this->workspace = Workspace::create(['name' => 'A', 'slug' => 'a']);
    $this->integration = TelegramIntegration::create([
        'workspace_id' => $this->workspace->id, 'bot_token' => 'synthetic', 'is_active' => true,
        'manager_chat_id' => '-900', 'webhook_secret' => str_repeat('q', 48),
    ]);
    $this->quota = Subscription::create([
        'workspace_id' => $this->workspace->id, 'status' => 'active', 'leads_limit' => 2,
        'starts_at' => now()->subDay(),
    ]);
    $this->update = new ProcessTelegramUpdateJob($this->integration->id, ['message' => [
        'message_id' => 1, 'chat' => ['id' => 12], 'from' => ['id' => 12, 'first_name' => 'Пётр'],
        'text' => 'Телефон +7 999 123-45-67, бюджет 50000 руб.',
    ]]);
    $this->responses = Http::sequence();
    $this->interrupted = static fn (Request $request): never => throw new ResponseException(
        'Interrupted after headers', $request->toPsrRequest(), new Response(502, [], 'private-response-fragment'),
    );
    Http::fake(['https://api.telegram.org/botsynthetic/sendMessage' => $this->responses]);
    $this->prepare = function (): ManagerDelivery {
        $this->responses->push(['ok' => true]);
        $this->update->handle(app(QualifyLeadAction::class));
        Queue::assertPushed(DeliverManagerAlertJob::class, 1);
        expect(Message::whereDirection('outgoing')->sole()->ai_metadata['delivered'])->toBeTrue();

        return ManagerDelivery::sole();
    };
    $this->send = function (): void {
        Queue::pushed(DeliverManagerAlertJob::class)->first()->handle(app(DeliverManagerAlertAction::class));
    };
});

test('one committed intent survives dispatch loss, records acceptance and never follows manual status changes', function (): void {
    $delivery = ($this->prepare)();
    expect($delivery->status)->toBe('pending')->and($delivery->toArray())->toBe(['id' => $delivery->id]);
    $this->mock(LeadAnalyzerInterface::class)->shouldNotReceive('analyze');
    $this->update->handle(app(QualifyLeadAction::class));
    Queue::assertPushed(DeliverManagerAlertJob::class, 1);
    $this->artisan('telegram:recover-deliveries')->assertSuccessful();
    Queue::assertPushed(DeliverManagerAlertJob::class, 2);
    $this->responses->push(['ok' => true, 'result' => ['message_id' => 31, 'chat' => ['id' => -900]]]);
    ($this->send)();
    Lead::sole()->update(['status' => 'new']);
    ($this->send)();
    $attempt = ManagerDeliveryAttempt::sole();
    expect($attempt->telegram_chat_id)->toBe('-900')->and($attempt->telegram_message_id)->toBe(31)
        ->and($attempt->status)->toBe('delivered')->and($attempt->finished_at)->not->toBeNull()
        ->and($attempt->toArray())->toBe(['id' => $attempt->id])
        ->and(ManagerDelivery::sole()->status)->toBe('delivered')->and(Lead::sole()->status)->toBe('new')
        ->and($this->quota->fresh()->leads_used)->toBe(1);
    Http::assertSentCount(2);
});

test('ambiguous and permanent results do not authorize any automatic retry', function (int $status, array $body, string $expected, string $code): void {
    $delivery = ($this->prepare)();
    if ($status === 0) {
        $this->responses->pushFailedConnection();
    } else {
        $this->responses->push($body, $status);
    }
    ($this->send)();
    $this->travel(2)->days();
    $this->artisan('telegram:recover-deliveries')->assertSuccessful();
    ($this->send)();
    $attempt = ManagerDeliveryAttempt::sole();
    expect($delivery->fresh()->status)->toBe($expected)->and($attempt->status)->toBe($expected)
        ->and($attempt->error_code)->toBe($code)->and($attempt->telegram_message_id)->toBeNull()
        ->and(Lead::sole()->status)->toBe('qualified')
        ->and(Message::whereDirection('outgoing')->sole()->ai_metadata['delivered'])->toBeTrue();
    Queue::assertPushed(DeliverManagerAlertJob::class, 1);
    Http::assertSentCount(2);
})->with([
    'transport' => [0, [], 'unknown', 'transport'],
    'gateway error' => [503, ['ok' => false, 'error_code' => 503], 'unknown', 'http_5xx'],
    'incomplete receipt' => [200, ['ok' => true], 'unknown', 'unverified_response'],
    'wrong chat' => [200, ['ok' => true, 'result' => ['message_id' => 1, 'chat' => ['id' => 44]]], 'unknown', 'unverified_response'],
    'unverified refusal' => [429, [], 'unknown', 'unverified_response'],
    'forbidden' => [403, ['ok' => false, 'error_code' => 403], 'failed', 'telegram_403'],
]);

test('transport details never escape the manager job or enter the delivery history', function (): void {
    $delivery = ($this->prepare)();
    $job = Queue::pushed(DeliverManagerAlertJob::class)->first();
    expect(serialize($job))->not->toContain($this->integration->bot_token, $delivery->card);
    Log::spy();
    $this->responses->pushResponse($this->interrupted);
    ($this->send)();
    $attempt = ManagerDeliveryAttempt::sole();
    expect($attempt->error_code)->toBe('transport')->and($attempt->status)->toBe('unknown')
        ->and(json_encode([$delivery->fresh()->getAttributes(), $attempt->getAttributes()], JSON_THROW_ON_ERROR))
        ->not->toContain('private-response-fragment', $this->integration->bot_token);
    Log::shouldNotHaveReceived('warning');
    Log::shouldNotHaveReceived('error');
    $this->assertDatabaseCount('failed_jobs', 0);
});

test('a client transport error only reports the safe retry reason', function (): void {
    Log::spy();
    $this->responses->pushResponse($this->interrupted);
    expect(fn () => $this->update->handle(app(QualifyLeadAction::class)))
        ->toThrow(RuntimeException::class, 'Telegram delivery failed; retry the saved response.');
    Log::shouldHaveReceived('warning')->once()->with('Telegram API connection failed.', ['method' => 'sendMessage']);
    expect(ManagerDelivery::sole()->available_at)->toBeNull();
    Queue::assertNothingPushed();
});

test('another qualifying message cannot bypass a pending or unknown delivery', function (): void {
    $delivery = ($this->prepare)();
    foreach ([2, 3] as $id) {
        $this->update->payload['message']['message_id'] = $id;
        $this->responses->push(['ok' => true]);
        $this->update->handle(app(QualifyLeadAction::class));
        if ($id === 2) {
            $this->responses->push(['ok' => false], 502);
            ($this->send)();
        }
    }
    expect(ManagerDelivery::sole()->id)->toBe($delivery->id)
        ->and($delivery->fresh()->status)->toBe('unknown')
        ->and(ManagerDeliveryAttempt::count())->toBe(1)
        ->and($this->quota->fresh()->leads_used)->toBe(1);
    Queue::assertPushed(DeliverManagerAlertJob::class, 1);
    Http::assertSentCount(4);
});

test('explicit throttling respects retry_after, backoff and the three attempt cap', function (): void {
    $delivery = ($this->prepare)();
    foreach ([20, 30, 60] as $i => $seconds) {
        $this->responses->push(['ok' => false, 'error_code' => 429, 'parameters' => ['retry_after' => 20]], 429);
        ($this->send)();
        $this->travel($seconds - 1)->seconds();
        ($this->send)();
        expect(ManagerDeliveryAttempt::count())->toBe($i + 1);
        $this->travel(2)->seconds();
    }
    ($this->send)();
    expect($delivery->fresh()->status)->toBe('failed')->and(ManagerDeliveryAttempt::count())->toBe(3)
        ->and(ManagerDeliveryAttempt::whereStatus('failed')->count())->toBe(3);
    Http::assertSentCount(4);
});

test('manual handoff suppresses a pending send without inventing a receipt', function (): void {
    $delivery = ($this->prepare)();
    Lead::sole()->update(['status' => 'handoff']);
    ($this->send)();
    expect($delivery->fresh()->status)->toBe('skipped')->and(ManagerDeliveryAttempt::count())->toBe(0);
    Http::assertSentCount(1);
});

test('disabling an integration after claim skips HTTP without an ambiguous outcome', function (): void {
    $delivery = ($this->prepare)();
    Event::listen(TransactionCommitted::class, function (): void {
        $this->integration->update(['is_active' => false]);
    });
    ($this->send)();
    expect($delivery->fresh()->status)->toBe('skipped')
        ->and(ManagerDeliveryAttempt::sole()->error_code)->toBe('integration_unavailable');
    Http::assertSentCount(1);
});

test('a stale worker cannot start HTTP or confirm an expired attempt', function (): void {
    $delivery = ($this->prepare)();
    Event::listen(TransactionCommitted::class, function (): void {
        $this->travel(46)->seconds();
    });
    ($this->send)();
    $attempt = ManagerDeliveryAttempt::sole();
    app(FinishManagerDeliveryAction::class)->execute($delivery->workspace_id, $delivery->id, $attempt->id,
        ManagerSendResult::accepted('-900', 999));
    expect($delivery->fresh()->status)->toBe('unknown')->and($attempt->fresh()->error_code)->toBe('lease_expired')
        ->and($attempt->fresh()->telegram_message_id)->toBeNull();
    Http::assertSentCount(1);
});

test('a foreign workspace cannot claim or list the intent or its attempts', function (): void {
    $delivery = ($this->prepare)();
    $other = Workspace::create(['name' => 'B', 'slug' => 'b']);
    app(DeliverManagerAlertAction::class)->execute($other->id, $delivery->id);
    Http::assertSentCount(1);
    $this->responses->push(['ok' => false], 500);
    ($this->send)();
    $this->actingAs(User::factory()->create(['workspace_id' => $other->id]));
    expect(ManagerDelivery::count())->toBe(0)->and(ManagerDeliveryAttempt::count())->toBe(0);
});

test('a missing client confirmation blocks the manager and eventually stops suppressing future alerts', function (): void {
    $this->responses->push(['ok' => false], 503);
    expect(fn () => $this->update->handle(app(QualifyLeadAction::class)))->toThrow(RuntimeException::class);
    $delivery = ManagerDelivery::sole();
    app(DeliverManagerAlertAction::class)->execute($delivery->workspace_id, $delivery->id);
    $this->travel(16)->minutes();
    $this->artisan('telegram:recover-deliveries')->assertSuccessful();
    expect($delivery->fresh()->error_code)->toBe('client_unconfirmed');
    Queue::assertNothingPushed();
    $this->update->payload['message']['message_id'] = 2;
    $this->responses->push(['ok' => true]);
    $this->update->handle(app(QualifyLeadAction::class));
    Queue::assertPushed(DeliverManagerAlertJob::class, 1);
    expect(ManagerDelivery::whereStatus('pending')->count())->toBe(1);
});

test('pre-tracking snapshots are never imported by the scheduler or replayed by an update', function (): void {
    $delivery = ($this->prepare)();
    $delivery->delete();
    $this->artisan('telegram:recover-deliveries')->assertSuccessful();
    $this->update->handle(app(QualifyLeadAction::class));
    ($this->send)();
    expect(ManagerDelivery::count())->toBe(0)->and(Lead::sole()->status)->toBe('qualified');
    Http::assertSentCount(1);
});
