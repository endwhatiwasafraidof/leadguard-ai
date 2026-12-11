<?php

declare(strict_types=1);

use App\Models\Lead;
use App\Models\Message;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->workspace = Workspace::create(['name' => 'Company A', 'slug' => 'company-a']);
    $this->otherWorkspace = Workspace::create(['name' => 'Company B', 'slug' => 'company-b']);
    $this->user = User::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->ownLead = Lead::create([
        'workspace_id' => $this->workspace->id, 'external_chat_id' => '100',
        'client_name' => 'Alice', 'telegram_username' => 'alice_test', 'phone' => '79991112233',
        'temperature' => 'hot', 'score' => 90, 'last_message_at' => now(),
        'extracted_data' => ['phone' => '78881112233', 'budget' => 50000],
    ]);
    $this->otherLead = Lead::create([
        'workspace_id' => $this->otherWorkspace->id, 'external_chat_id' => '200',
        'client_name' => 'Alice B', 'telegram_username' => 'alice_test', 'phone' => '79991112233',
        'temperature' => 'hot', 'score' => 100,
    ]);
    Subscription::create([
        'workspace_id' => $this->workspace->id, 'plan' => 'pro', 'status' => 'active',
        'leads_limit' => 100, 'leads_used' => 30, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(),
    ]);
});

test('dashboard shares workspace and subscription and only shows own leads and messages', function (): void {
    Message::create(['workspace_id' => $this->workspace->id, 'lead_id' => $this->ownLead->id, 'direction' => 'incoming', 'sender_type' => 'client', 'content' => 'Hello']);
    // Even an incorrectly linked message from another tenant must stay private.
    Message::create(['workspace_id' => $this->otherWorkspace->id, 'lead_id' => $this->ownLead->id, 'direction' => 'outgoing', 'sender_type' => 'ai', 'content' => 'Private']);
    $this->actingAs($this->user)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->component('Dashboard')->where('workspace.id', $this->workspace->id)->where('workspace.name', 'Company A')
        ->where('subscription.plan', 'pro')->where('subscription.leads_used', 30)
        ->where('metrics.total_leads', 1)->where('metrics.hot_leads', 1)->where('metrics.average_score', 90)
        ->where('metrics.remaining_quota', 70)->has('leads.data', 1)->where('leads.data.0.id', $this->ownLead->id)
        ->has('leads.data.0.messages', 1)->where('leads.data.0.messages.0.content', 'Hello'));
});

test('filters search each supported field without exposing another workspace', function (string $search): void {
    $this->actingAs($this->user)->get('/dashboard?'.http_build_query(['temperature' => 'hot', 'search' => $search]))
        ->assertOk()->assertInertia(fn (Assert $page): Assert => $page->has('leads.data', 1)->where('leads.data.0.id', $this->ownLead->id));
})->with(['Alice', 'alice_test', '79991112233', '78881112233']);

test('temperature filter does not change company metrics', function (): void {
    $this->actingAs($this->user)->get('/dashboard?temperature=cold')->assertInertia(fn (Assert $page): Assert => $page
        ->has('leads.data', 0)->where('metrics.total_leads', 1));
});

test('leads are ordered by latest message and include complete chronological history', function (): void {
    $older = Lead::create(['workspace_id' => $this->workspace->id, 'external_chat_id' => '300', 'last_message_at' => now()->subDay()]);
    foreach (range(1, 25) as $index) {
        Message::create(['workspace_id' => $this->workspace->id, 'lead_id' => $this->ownLead->id, 'direction' => 'incoming', 'sender_type' => 'client', 'content' => 'Message '.$index, 'created_at' => now()->subMinutes(26 - $index)]);
    }
    $this->actingAs($this->user)->get('/dashboard')->assertInertia(fn (Assert $page): Assert => $page
        ->where('leads.data.0.id', $this->ownLead->id)->where('leads.data.1.id', $older->id)
        ->has('leads.data.0.messages', 25)->where('leads.data.0.messages.0.content', 'Message 1')
        ->where('leads.data.0.messages.24.content', 'Message 25'));
});

test('owner can update every supported status without changing tenant', function (string $status): void {
    $this->actingAs($this->user)->from('/dashboard')->patch(route('leads.status.update', $this->ownLead), [
        'status' => $status, 'workspace_id' => $this->otherWorkspace->id,
    ])->assertRedirect('/dashboard');
    $this->assertDatabaseHas('leads', ['id' => $this->ownLead->id, 'workspace_id' => $this->workspace->id, 'status' => $status]);
})->with(['new', 'qualifying', 'qualified', 'handoff', 'closed']);

test('another workspace lead cannot be updated even with forged workspace input', function (): void {
    $this->actingAs($this->user)->patch(route('leads.status.update', $this->otherLead), [
        'status' => 'closed', 'workspace_id' => $this->otherWorkspace->id,
    ])->assertNotFound();
    $this->assertDatabaseHas('leads', ['id' => $this->otherLead->id, 'status' => 'new']);
});

test('invalid status and filters are rejected', function (): void {
    $this->actingAs($this->user)->patch(route('leads.status.update', $this->ownLead), ['status' => 'invalid'])->assertSessionHasErrors('status');
    $this->get('/dashboard?temperature=invalid')->assertSessionHasErrors('temperature');
    $this->get('/dashboard?search[]=invalid')->assertSessionHasErrors('search');
    $this->assertDatabaseHas('leads', ['id' => $this->ownLead->id, 'status' => 'new']);
});

test('missing or expired subscription has zero quota and overuse is clamped', function (): void {
    $subscription = Subscription::firstOrFail();
    $subscription->update(['ends_at' => now()->subMinute()]);
    $this->actingAs($this->user)->get('/dashboard')->assertInertia(fn (Assert $page): Assert => $page->where('subscription', null)->where('metrics.remaining_quota', 0));
    $subscription->update(['ends_at' => now()->addDay(), 'leads_used' => 150]);
    $this->get('/dashboard')->assertInertia(fn (Assert $page): Assert => $page->where('metrics.remaining_quota', 0));
});

test('user without workspace cannot read or update business data', function (): void {
    $user = User::factory()->create(['workspace_id' => null]);
    $this->actingAs($user)->get('/dashboard')->assertForbidden();
    $this->patch(route('leads.status.update', $this->ownLead), ['status' => 'closed'])->assertForbidden();
});

test('guests cannot access leads', function (): void {
    $this->get('/dashboard')->assertRedirect('/login');
    $this->patch(route('leads.status.update', $this->ownLead), ['status' => 'closed'])->assertRedirect('/login');
});
