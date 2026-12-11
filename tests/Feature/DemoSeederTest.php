<?php

declare(strict_types=1);

use App\Models\KnowledgeItem;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

test('demo seed provides coherent workspace quota conversations and paid history', function (): void {
    $this->seed(DatabaseSeeder::class);
    $owner = User::where('email', 'owner@leadguard.demo')->firstOrFail();
    expect($owner->workspace->name)->toBe('Студия веб-разработки «Вектор»');
    $this->assertDatabaseCount('leads', 7);
    foreach (['hot' => 2, 'warm' => 2, 'cold' => 2, 'spam' => 1] as $temperature => $count) {
        expect(Lead::where('workspace_id', $owner->workspace_id)->where('temperature', $temperature)->count())->toBe($count);
    }
    foreach (Lead::where('temperature', 'hot')->with('messages')->get() as $lead) {
        expect($lead->messages)->toHaveCount(6)->and($lead->phone)->not->toBeNull()
            ->and($lead->extracted_data['budget'])->not->toBeEmpty()
            ->and($lead->messages->last()->created_at->equalTo($lead->last_message_at))->toBeTrue();
    }
    expect(KnowledgeItem::where('workspace_id', $owner->workspace_id)->count())->toBe(5);
    $subscription = Subscription::where('workspace_id', $owner->workspace_id)->firstOrFail();
    expect($subscription->plan)->toBe('pro')->and($subscription->leads_limit)->toBe(500)->and($subscription->leads_used)->toBe(7);
    $payment = Payment::where('workspace_id', $owner->workspace_id)->firstOrFail();
    expect($payment->status)->toBe('succeeded')->and($payment->subscription_id)->toBe($subscription->id)->and($payment->amount)->toBe('1990.00');
    $this->actingAs($owner)->get('/dashboard')->assertOk();
    $this->get('/billing')->assertOk();
});
