<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class RegisterWorkspaceOwnerAction
{
    public function execute(
        string $companyName,
        string $ownerName,
        string $email,
        string $plainPassword,
    ): User {
        return DB::transaction(function () use ($companyName, $ownerName, $email, $plainPassword): User {
            $baseSlug = Str::slug($companyName);
            $slug = ($baseSlug !== '' ? $baseSlug : 'workspace') . '-' . Str::lower(Str::random(5));

            $workspace = Workspace::create([
                'name' => $companyName,
                'slug' => $slug,
                'plan' => 'free',
                'settings' => [
                    'bot_tone' => 'friendly_professional',
                    'notify_on_score' => 70,
                ],
            ]);

            $user = User::create([
                'workspace_id' => $workspace->id,
                'name' => $ownerName,
                'email' => $email,
                'password' => Hash::make($plainPassword),
                'role' => 'owner',
            ]);

            Subscription::create([
                'workspace_id' => $workspace->id,
                'plan' => 'free',
                'status' => 'active',
                'leads_limit' => 50,
                'leads_used' => 0,
                'starts_at' => now(),
                'ends_at' => now()->addMonth(),
                'auto_renew' => false,
            ]);

            return $user;
        });
    }
}