<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->component('Profile/Edit')->where('workspace', null)->where('mustVerifyEmail', false));
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    $this->assertSame('Test User', $user->name);
    $this->assertSame('test@example.com', $user->email);
    $this->assertNull($user->email_verified_at);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertNotNull($user->refresh()->email_verified_at);
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete('/profile', [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    $this->assertGuest();
    $this->assertNull($user->fresh());
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->delete('/profile', [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect('/profile');

    $this->assertNotNull($user->fresh());
});

function profileWorkspace(string $slug): Workspace
{
    return Workspace::create(['name' => 'Студия', 'slug' => $slug, 'plan' => 'pro', 'settings' => ['tone' => 'friendly']]);
}

test('only the authenticated owners company name changes and shared props reflect it', function (): void {
    $company = profileWorkspace('mine');
    $other = profileWorkspace('other');
    $owner = User::factory()->create(['workspace_id' => $company->id, 'role' => 'owner']);
    $this->actingAs($owner)->patch('/profile/workspace', [
        'name' => '  Новая студия  ', 'workspace_id' => $other->id, 'id' => $other->id,
        'role' => 'member', 'slug' => 'changed', 'plan' => 'business', 'settings' => ['tone' => 'changed'],
    ])->assertRedirect('/profile')->assertSessionHasNoErrors();
    $this->get('/profile')->assertInertia(fn (Assert $page): Assert => $page
        ->where('workspace.name', 'Новая студия')->where('workspace.id', $company->id));
    expect($company->refresh()->only('name', 'slug', 'plan', 'settings'))->toBe([
        'name' => 'Новая студия', 'slug' => 'mine', 'plan' => 'pro', 'settings' => ['tone' => 'friendly'],
    ])->and($other->fresh()->name)->toBe('Студия')
        ->and($owner->fresh()->role)->toBe('owner')->and($owner->fresh()->workspace_id)->toBe($company->id);
});

test('guests members and unattached users cannot rename a company', function (): void {
    $company = profileWorkspace('private');
    $payload = ['name' => 'Changed', 'role' => 'owner', 'workspace_id' => $company->id];
    $this->patch('/profile/workspace', $payload)->assertRedirect(route('login'));
    $member = User::factory()->create(['workspace_id' => $company->id, 'role' => 'member']);
    $this->actingAs($member)->patch('/profile/workspace', $payload)->assertForbidden();
    $this->actingAs(User::factory()->create())->patch('/profile/workspace', $payload)->assertForbidden();
    expect($company->fresh()->name)->toBe('Студия')->and($member->fresh()->role)->toBe('member');
});

test('invalid workspace names leave the company untouched', function (): void {
    $company = profileWorkspace('validation');
    $this->actingAs(User::factory()->create(['workspace_id' => $company->id, 'role' => 'owner']));
    foreach (['  ', str_repeat('Я', 121), ['nested']] as $name) {
        $this->patch('/profile/workspace', ['name' => $name])->assertSessionHasErrors('name');
        expect($company->fresh()->name)->toBe('Студия');
    }
});

test('profile cannot change membership or accept an email in use', function (): void {
    $member = User::factory()->create(['role' => 'member']);
    $other = User::factory()->create();
    $this->actingAs($member)->patch('/profile', ['email' => $other->email, 'name' => 'Rejected'])
        ->assertSessionHasErrors('email');
    expect($member->fresh()->email)->toBe($member->email)->and($member->fresh()->name)->toBe($member->name);
    $this->patch('/profile', ['name' => 'New', 'email' => $member->email,
        'role' => 'owner', 'workspace_id' => profileWorkspace('blocked')->id])->assertSessionHasNoErrors();
    expect($member->refresh()->role)->toBe('member')->and($member->workspace_id)->toBeNull();
});

test('an attached owner cannot delete their account even with the correct password', function (): void {
    $company = profileWorkspace('owned');
    $owner = User::factory()->create(['workspace_id' => $company->id, 'role' => 'owner']);
    $this->actingAs($owner)->deleteJson('/profile', ['password' => 'password', 'role' => 'member', 'workspace_id' => null])
        ->assertForbidden()->assertJsonPath('message', 'Аккаунт владельца нельзя удалить. Компания останется без владельца.');
    $this->assertAuthenticatedAs($owner);
    expect($company->users()->where('role', 'owner')->sole()->id)->toBe($owner->id);
});

test('deleting a member keeps the workspace owner and other company data intact', function (): void {
    $company = profileWorkspace('kept');
    $owner = User::factory()->create(['workspace_id' => $company->id, 'role' => 'owner']);
    $member = User::factory()->create(['workspace_id' => $company->id, 'role' => 'member']);
    $this->actingAs($member)->delete('/profile', ['password' => 'password', 'id' => $owner->id])->assertRedirect('/');
    $this->assertGuest();
    $this->assertModelMissing($member);
    $this->assertModelExists($company);
    expect($company->users()->sole()->id)->toBe($owner->id)->and($company->fresh()->plan)->toBe('pro');
});
