<?php

declare(strict_types=1);

use App\Models\KnowledgeItem;
use App\Models\TelegramIntegration;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->workspace = Workspace::create(['name' => 'Company A', 'slug' => 'company-a']);
    $this->otherWorkspace = Workspace::create(['name' => 'Company B', 'slug' => 'company-b']);
    $this->user = User::factory()->create(['workspace_id' => $this->workspace->id, 'role' => 'owner']);
    $this->itemData = ['title' => 'Consultation', 'category' => 'pricing', 'content' => 'Consultation costs 5000 RUB.', 'is_active' => true, 'sort_order' => 5];
    $this->item = KnowledgeItem::create(['workspace_id' => $this->workspace->id, ...$this->itemData]);
    $this->otherItem = KnowledgeItem::create(['workspace_id' => $this->otherWorkspace->id, ...$this->itemData, 'title' => 'Private prices']);
    $this->token = '123456789:TEST_TOKEN_FOR_COMPANY_A';
    $this->otherToken = '987654321:PRIVATE_TOKEN_FOR_COMPANY_B';
    $this->otherIntegration = TelegramIntegration::create([
        'workspace_id' => $this->otherWorkspace->id, 'bot_token' => $this->otherToken,
        'bot_username' => 'company_b_bot', 'webhook_secret' => str_repeat('b', 48),
        'manager_chat_id' => '22222',
    ]);
    $this->telegramData = ['bot_token' => $this->token, 'bot_username' => '@company_a_bot', 'manager_chat_id' => '-1001234567890', 'is_active' => true];
    config(['app.url' => 'https://leadguard.test']);
    URL::forceRootUrl('https://leadguard.test');
    URL::forceScheme('https');
    Http::preventStrayRequests();
    Http::fake(['https://api.telegram.org/bot123456789:*/getMe' => Http::response([
        'ok' => true, 'result' => ['id' => 123456789, 'is_bot' => true, 'first_name' => 'Company A'],
    ])]);
});

test('knowledge base lists and filters only workspace items including inactive items', function (): void {
    $faq = KnowledgeItem::create(['workspace_id' => $this->workspace->id, ...$this->itemData, 'category' => 'faq', 'is_active' => false, 'sort_order' => 1]);
    $this->actingAs($this->user)->get('/knowledge-base')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->component('KnowledgeBase/Index')->has('items.data', 2)->where('items.data.0.id', $faq->id)
        ->where('items.data.0.is_active', false)->where('items.data.1.id', $this->item->id));
    $this->get('/knowledge-base?category=pricing')->assertInertia(fn (Assert $page): Assert => $page
        ->has('items.data', 1)->where('items.data.0.id', $this->item->id)->where('filters.category', 'pricing'));
    $this->get('/knowledge-base?category=general')->assertInertia(fn (Assert $page): Assert => $page->has('items.data', 0));
});

test('knowledge CRUD assigns workspace server side and supports disabling an item', function (): void {
    $this->actingAs($this->user)->from('/knowledge-base')->post('/knowledge-base', [
        ...$this->itemData, 'title' => 'New FAQ', 'category' => 'faq', 'workspace_id' => $this->otherWorkspace->id,
    ])->assertRedirect('/knowledge-base')->assertSessionHas('success');
    $created = KnowledgeItem::where('title', 'New FAQ')->firstOrFail();
    expect($created->workspace_id)->toBe($this->workspace->id);
    $this->put(route('knowledge-base.update', $created), [
        ...$this->itemData, 'title' => 'Updated FAQ', 'is_active' => false, 'workspace_id' => $this->otherWorkspace->id,
    ])->assertRedirect('/knowledge-base');
    $this->assertDatabaseHas('knowledge_items', ['id' => $created->id, 'title' => 'Updated FAQ', 'is_active' => false, 'workspace_id' => $this->workspace->id]);
    $this->delete(route('knowledge-base.destroy', $created))->assertRedirect('/knowledge-base');
    $this->assertDatabaseMissing('knowledge_items', ['id' => $created->id]);
});

test('foreign knowledge items cannot be updated or deleted', function (): void {
    $this->actingAs($this->user)->put(route('knowledge-base.update', $this->otherItem), [
        ...$this->itemData, 'workspace_id' => $this->otherWorkspace->id,
    ])->assertNotFound();
    $this->delete(route('knowledge-base.destroy', $this->otherItem))->assertNotFound();
    $this->assertDatabaseHas('knowledge_items', ['id' => $this->otherItem->id, 'title' => 'Private prices']);
});

test('knowledge validation rejects invalid content and category filters', function (): void {
    $this->actingAs($this->user)->post('/knowledge-base', [
        'title' => '', 'category' => 'other', 'content' => '', 'is_active' => 'yes', 'sort_order' => -1,
    ])->assertSessionHasErrors(['title', 'category', 'content', 'is_active', 'sort_order']);
    $this->put(route('knowledge-base.update', $this->item), [...$this->itemData, 'category' => 'other'])->assertSessionHasErrors('category');
    $this->get('/knowledge-base?category=other')->assertSessionHasErrors('category');
    $this->assertDatabaseCount('knowledge_items', 2);
});

test('knowledge pagination keeps category filter', function (): void {
    foreach (range(1, 21) as $index) {
        KnowledgeItem::create(['workspace_id' => $this->workspace->id, ...$this->itemData, 'category' => 'faq', 'title' => 'FAQ '.$index]);
    }
    $this->actingAs($this->user)->get('/knowledge-base?category=faq')->assertInertia(fn (Assert $page): Assert => $page
        ->has('items.data', 20)->where('items.total', 21)
        ->where('items.next_page_url', fn (string $url): bool => str_contains($url, 'category=faq')));
});

test('Telegram page starts empty even when another workspace has an integration', function (): void {
    $response = $this->actingAs($this->user)->get('/integrations/telegram')->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('Settings/Telegram')->where('integration', null));
    $response->assertDontSee($this->otherToken)->assertDontSee('company_b_bot')->assertDontSee(str_repeat('b', 48));
});

test('saving Telegram generates secret encrypts token and only exposes safe props', function (): void {
    $this->actingAs($this->user)->post('/integrations/telegram', [
        ...$this->telegramData, 'workspace_id' => $this->otherWorkspace->id,
        'id' => $this->otherIntegration->id, 'webhook_secret' => 'forged-secret', 'webhook_header_secret' => 'supplied',
    ])->assertRedirect(route('integrations.telegram.index'))->assertSessionHas('success');
    $integration = TelegramIntegration::firstOrFail();
    $secret = $integration->webhook_header_secret;
    $ciphertext = $integration->getRawOriginal('webhook_header_secret');
    expect($secret)->toMatch('/\A[A-Za-z0-9_-]{1,256}\z/')->not->toBe('supplied')
        ->not->toBe($integration->webhook_secret)->not->toBe($this->otherIntegration->webhook_header_secret)
        ->and(decrypt($ciphertext, false))->toBe($secret)
        ->and($integration->toArray())->not->toHaveKey('webhook_header_secret')
        ->and($integration->toJson())->not->toContain($secret);
    expect($integration->workspace_id)->toBe($this->workspace->id)
        ->and($integration->webhook_secret)->toHaveLength(48)->not->toBe(str_repeat('b', 48))
        ->and($integration->bot_token)->toBe($this->token)
        ->and($integration->getRawOriginal('bot_token'))->not->toBe($this->token);
    $response = $this->get('/integrations/telegram')->assertInertia(fn (Assert $page): Assert => $page
        ->has('integration', 7)->where('integration.has_token', true)->where('integration.identity_verified', true)
        ->where('integration.bot_username', 'company_a_bot')->where('integration.manager_chat_id', '-1001234567890')
        ->where('integration.is_active', true)->where('integration.last_webhook_at', null)
        ->where('integration.webhook_url', 'https://leadguard.test/api/webhooks/telegram/'.$integration->webhook_secret)
        ->missing('integration.bot_token')->missing('integration.webhook_secret')->missing('integration.webhook_header_secret')
        ->where('flash.success', 'Токен проверен и сохранён. Доставку заявок проверьте отдельно.'));
    $response->assertDontSee($this->token)->assertDontSee($integration->getRawOriginal('bot_token'))->assertDontSee($this->otherToken)
        ->assertDontSee($secret)->assertDontSee($ciphertext);
    Http::assertSentCount(1);
    Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/getMe'));
});

test('blank or omitted token keeps old token and secret without creating duplicates', function (bool $omitToken): void {
    $this->actingAs($this->user)->post('/integrations/telegram', $this->telegramData);
    $integration = TelegramIntegration::firstOrFail();
    $secret = $integration->webhook_secret;
    $headerSecret = $integration->webhook_header_secret;
    $data = ['bot_username' => 'updated_bot', 'manager_chat_id' => null, 'is_active' => false];
    if (! $omitToken) {
        $data['bot_token'] = '   ';
    }
    $this->post('/integrations/telegram', $data)->assertSessionHasNoErrors();
    $integration->refresh();
    expect($integration->bot_token)->toBe($this->token)->and($integration->webhook_secret)->toBe($secret)
        ->and($integration->webhook_header_secret)->toBe($headerSecret)
        ->and($integration->bot_username)->toBe('updated_bot')->and($integration->manager_chat_id)->toBeNull()
        ->and($integration->is_active)->toBeFalse();
    $this->assertDatabaseCount('telegram_integrations', 2);
    $this->assertDatabaseHas('telegram_integrations', ['id' => $this->otherIntegration->id, 'bot_username' => 'company_b_bot']);
})->with([false, true]);

test('new token replaces stored token without returning it', function (): void {
    $this->actingAs($this->user)->post('/integrations/telegram', $this->telegramData);
    $this->post('/integrations/telegram', [...$this->telegramData, 'bot_token' => '123456789:REPLACEMENT_TOKEN'])->assertSessionHasNoErrors();
    expect(TelegramIntegration::firstOrFail()->bot_token)->toBe('123456789:REPLACEMENT_TOKEN');
    $this->get('/integrations/telegram')->assertDontSee('123456789:REPLACEMENT_TOKEN');
});

test('first token is required and token is excluded from flashed validation input', function (): void {
    $this->actingAs($this->user)->from('/integrations/telegram')->post('/integrations/telegram', [...$this->telegramData, 'bot_token' => ''])
        ->assertSessionHasErrors('bot_token');
    $this->post('/integrations/telegram', [...$this->telegramData, 'bot_username' => 'invalid username', 'webhook_header_secret' => 'supplied'])
        ->assertSessionHasErrors('bot_username')->assertSessionMissing('_old_input.bot_token')->assertSessionMissing('_old_input.webhook_header_secret');
    $this->post('/integrations/telegram', [...$this->telegramData, 'bot_token' => '123:token/extra-path', 'manager_chat_id' => 'username'])
        ->assertSessionHasErrors(['bot_token', 'manager_chat_id'])->assertSessionMissing('_old_input.bot_token');
    $this->assertDatabaseCount('telegram_integrations', 1);
    Http::assertNothingSent();
});

test('webhook registration sends only current workspace credentials and configured URL', function (): void {
    $this->actingAs($this->user)->post('/integrations/telegram', $this->telegramData);
    $integration = TelegramIntegration::firstOrFail();
    $endpoint = 'https://api.telegram.org/bot'.$this->token.'/setWebhook';
    Http::assertSentCount(1);
    Http::fake([$endpoint => Http::response(['ok' => true, 'result' => true])]);
    URL::forceRootUrl('https://different-host.test');
    $this->post('/integrations/telegram/register-webhook', ['workspace_id' => $this->otherWorkspace->id])
        ->assertRedirect(route('integrations.telegram.index'))->assertSessionHas('success', 'Webhook успешно привязан в Telegram.');
    $this->post('/integrations/telegram/register-webhook')->assertSessionHas('success');
    Http::assertSentCount(2);
    foreach (Http::recorded() as [$request]) {
        expect($request->method())->toBe('POST')->and($request->url())->toBe($endpoint)
            ->and($request['url'])->toBe('https://leadguard.test/api/webhooks/telegram/'.$integration->webhook_secret)
            ->and($request['secret_token'])->toBe($integration->webhook_header_secret)->not->toBe($integration->webhook_secret);
    }
    // Registering a webhook is not an incoming Telegram update.
    expect($integration->fresh()->last_webhook_at)->toBeNull();
});

test('legacy integration keeps its credentials and URL when prepared for registration', function (): void {
    $this->actingAs($this->user)->post('/integrations/telegram', $this->telegramData);
    $integration = TelegramIntegration::firstOrFail();
    $integration->webhook_header_secret = null;
    $integration->save();

    $this->post('/integrations/telegram/register-webhook')->assertSessionHas('error');
    Http::assertSentCount(1);
    $this->post('/integrations/telegram', [...$this->telegramData, 'bot_token' => ''])->assertSessionHasNoErrors();
    $prepared = $integration->fresh();
    expect($prepared->webhook_header_secret)->toBeString()->not->toBeEmpty()
        ->and($prepared->webhook_secret)->toBe($integration->webhook_secret)
        ->and($prepared->bot_token)->toBe($this->token);
    $endpoint = 'https://api.telegram.org/bot'.$this->token.'/setWebhook';
    Http::fake([$endpoint => Http::response(['ok' => true, 'result' => true])]);
    $this->post('/integrations/telegram/register-webhook')->assertSessionHas('success');
    Http::assertSent(fn (ClientRequest $request): bool => $request['secret_token'] === $prepared->webhook_header_secret);
});

test('Telegram API failure is sanitized and shown as flash error', function (int $status, array $body): void {
    $this->actingAs($this->user)->post('/integrations/telegram', $this->telegramData);
    Http::fake(['api.telegram.org/*' => Http::response([...$body, 'description' => $this->token], $status)]);
    $response = $this->post('/integrations/telegram/register-webhook')->assertSessionHas('error')->assertSessionMissing('success');
    expect(session('error'))->not->toContain($this->token);
    $this->get('/integrations/telegram')->assertDontSee($this->token)->assertInertia(fn (Assert $page): Assert => $page
        ->where('flash.error', 'Telegram не подтвердил привязку webhook. Проверьте токен и доступность HTTPS URL.'));
})->with([
    'unauthorized' => [401, ['ok' => false]],
    'application error' => [200, ['ok' => false]],
    'invalid result' => [200, ['ok' => true, 'result' => false]],
    'invalid JSON' => [200, []],
]);

test('Telegram connection failure is sanitized', function (): void {
    $this->actingAs($this->user)->post('/integrations/telegram', $this->telegramData);
    Http::fake(['api.telegram.org/*' => Http::failedConnection('Sensitive URL '.$this->token)]);
    $this->post('/integrations/telegram/register-webhook')->assertSessionHas('error', 'Не удалось связаться с Telegram. Попробуйте ещё раз.');
    expect(session('error'))->not->toContain($this->token);
});

test('webhook registration requires saved active integration and HTTPS URL', function (): void {
    $this->actingAs($this->user)->post('/integrations/telegram/register-webhook')->assertSessionHas('error');
    $this->post('/integrations/telegram', [...$this->telegramData, 'is_active' => false]);
    $this->post('/integrations/telegram/register-webhook')->assertSessionHas('error');
    $this->post('/integrations/telegram', $this->telegramData);
    URL::forceRootUrl('http://leadguard.test');
    config(['app.url' => 'http://leadguard.test']);
    URL::forceScheme('http');
    $this->post('/integrations/telegram/register-webhook')->assertSessionHas('error');
    Http::assertSentCount(2);
    Http::assertNotSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/setWebhook'));
});

test('users without workspace cannot access knowledge or Telegram', function (): void {
    $this->actingAs(User::factory()->create(['workspace_id' => null]));
    $this->get('/knowledge-base')->assertForbidden();
    $this->post('/knowledge-base', $this->itemData)->assertForbidden();
    $this->put(route('knowledge-base.update', $this->item), $this->itemData)->assertForbidden();
    $this->delete(route('knowledge-base.destroy', $this->item))->assertForbidden();
    $this->get('/integrations/telegram')->assertForbidden();
    $this->post('/integrations/telegram', $this->telegramData)->assertForbidden();
    $this->post('/integrations/telegram/register-webhook')->assertForbidden();
    Http::assertNothingSent();
});

test('guests cannot access knowledge or Telegram', function (): void {
    $this->get('/knowledge-base')->assertRedirect('/login');
    $this->post('/knowledge-base', $this->itemData)->assertRedirect('/login');
    $this->put(route('knowledge-base.update', $this->item), $this->itemData)->assertRedirect('/login');
    $this->delete(route('knowledge-base.destroy', $this->item))->assertRedirect('/login');
    $this->get('/integrations/telegram')->assertRedirect('/login');
    $this->post('/integrations/telegram', $this->telegramData)->assertRedirect('/login');
    $this->post('/integrations/telegram/register-webhook')->assertRedirect('/login');
    Http::assertNothingSent();
});
