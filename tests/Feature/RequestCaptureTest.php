<?php

declare(strict_types=1);

use App\Actions\Leads\QualifyLeadAction;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\RequestCapture;
use App\Jobs\ProcessPaymentWebhookJob;
use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\Subscription;
use App\Models\TelegramIntegration;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

// Laravel's normal test client starts after capture. Feed the HTTP entry point a synthetic SAPI request.
function captureIncomingRequest(Request $incoming): Request
{
    $server = $_SERVER;
    try {
        $_SERVER = $incoming->server->all();
        Request::setFactory(static fn (): Request => $incoming);

        return RequestCapture::capture();
    } finally {
        Request::setFactory(null);
        $_SERVER = $server;
    }
}

function handleCapturedRequest(Request $request): TestResponse
{
    $kernel = app(Kernel::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return TestResponse::fromBaseResponse($response, $request);
}

test('Telegram capture bounds stream reads before JSON parsing', function (): void {
    Queue::fake();
    config(['services.telegram.max_body_bytes' => 80]);
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, json_encode(['private' => str_repeat('x', 5000)], JSON_THROW_ON_ERROR));
    rewind($stream);
    $incoming = Request::create('/api/webhooks/%74elegram/test', 'POST', server: [
        'CONTENT_TYPE' => 'application/json', 'CONTENT_LENGTH' => '1',
    ], content: $stream);
    $request = captureIncomingRequest($incoming);
    expect(ftell($stream))->toBe(0);
    handleCapturedRequest($request)->assertStatus(413)->assertExactJson(['ok' => false]);
    expect(ftell($stream))->toBe(81);
    fclose($stream);
    Queue::assertNothingPushed();
});

test('a repeated captured update reaches the worker twice but consumes quota and delivers once', function (): void {
    Queue::fake();
    Http::fake(['https://api.telegram.org/bot123:test/sendMessage' => Http::response(['ok' => true])]);
    $workspace = Workspace::create(['name' => 'Capture', 'slug' => 'capture']);
    $integration = TelegramIntegration::create([
        'workspace_id' => $workspace->id, 'bot_token' => '123:test',
        'webhook_secret' => str_repeat('c', 48), 'is_active' => true,
    ]);
    $subscription = Subscription::create([
        'workspace_id' => $workspace->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(),
        'leads_limit' => 10, 'leads_used' => 0, 'status' => 'active',
    ]);
    $body = json_encode(['update_id' => 1, 'message' => [
        'message_id' => 100, 'chat' => ['id' => 123, 'type' => 'private'],
        'from' => ['id' => 123, 'is_bot' => false, 'first_name' => 'Иван'],
        'text' => 'Здравствуйте, сколько стоит консультация?',
    ]], JSON_THROW_ON_ERROR);
    config(['services.telegram.max_body_bytes' => strlen($body)]);

    foreach ([1, 2] as $attempt) {
        $incoming = Request::create('/api/webhooks/telegram/'.$integration->webhook_secret, 'POST', server: [
            'CONTENT_TYPE' => 'application/json; charset=utf-8',
            'HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN' => $integration->webhook_header_secret,
        ], content: $body);
        handleCapturedRequest(captureIncomingRequest($incoming))->assertOk()->assertExactJson(['ok' => true]);
        Queue::assertPushed(ProcessTelegramUpdateJob::class, $attempt);
        Queue::pushed(ProcessTelegramUpdateJob::class)->last()->handle(app(QualifyLeadAction::class));
    }

    $this->assertDatabaseCount('leads', 1);
    $this->assertDatabaseCount('messages', 2);
    expect($subscription->fresh()->leads_used)->toBe(1);
    Http::assertSentCount(1);
});

test('standard capture preserves Inertia and login form requests', function (): void {
    $login = Request::create('/login', 'GET', server: ['HTTP_X_INERTIA' => 'true']);
    $login->headers->set('X-Inertia-Version', app(HandleInertiaRequests::class)->version($login) ?? '');
    handleCapturedRequest(captureIncomingRequest($login))
        ->assertOk()->assertHeader('X-Inertia', 'true')->assertJsonPath('component', 'Auth/Login');
    $user = User::factory()->create();
    $form = Request::create('/login', 'POST', ['email' => $user->email, 'password' => 'password']);
    handleCapturedRequest(captureIncomingRequest($form))->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

test('standard capture preserves file uploads and form method overrides', function (): void {
    Route::put('/capture-upload', static function (Request $request): string {
        return $request->file('document')->getContent();
    });
    $file = UploadedFile::fake()->createWithContent('test.txt', 'upload data');
    $upload = Request::create('/capture-upload', 'POST', ['_method' => 'PUT'], files: [
        'document' => $file,
    ]);
    handleCapturedRequest(captureIncomingRequest($upload))->assertOk()->assertContent('upload data');
});

test('other JSON APIs still receive their payload through Laravel capture', function (): void {
    Queue::fake();
    config(['services.billing.driver' => 'demo', 'services.billing.webhook_secret' => 'test-only']);
    $body = json_encode([
        'type' => 'notification', 'event' => 'payment.succeeded',
        'object' => ['id' => 'example', 'status' => 'succeeded'],
    ], JSON_THROW_ON_ERROR);
    $webhook = Request::create('/api/webhooks/yookassa', 'POST', server: [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_BILLING_WEBHOOK_SECRET' => 'test-only',
    ], content: $body);
    handleCapturedRequest(captureIncomingRequest($webhook))->assertOk();
    Queue::assertPushed(ProcessPaymentWebhookJob::class, 1);
});
