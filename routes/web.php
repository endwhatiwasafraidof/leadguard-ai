<?php

declare(strict_types=1);

use App\Http\Controllers\BillingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KnowledgeItemController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TelegramIntegrationController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'plans' => array_map(
            static fn (array $plan): array => array_intersect_key($plan, array_flip(['name', 'price', 'leads_limit'])),
            config('billing.plans'),
        ),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('billing.checkout');
    Route::get('/billing/demo-checkout/{payment}', [BillingController::class, 'demo'])->name('billing.demo');
    Route::post('/billing/demo-checkout/{payment}/confirm', [BillingController::class, 'confirm'])->name('billing.demo.confirm');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/simulate-webhook', [DashboardController::class, 'simulate'])->middleware('throttle:10,1')->name('dashboard.simulate');
    Route::patch('/leads/{lead}/status', [DashboardController::class, 'updateStatus'])->name('leads.status.update');
    Route::get('/knowledge-base', [KnowledgeItemController::class, 'index'])->name('knowledge-base.index');
    Route::post('/knowledge-base', [KnowledgeItemController::class, 'store'])->name('knowledge-base.store');
    Route::put('/knowledge-base/{knowledgeItem}', [KnowledgeItemController::class, 'update'])->name('knowledge-base.update');
    Route::delete('/knowledge-base/{knowledgeItem}', [KnowledgeItemController::class, 'destroy'])->name('knowledge-base.destroy');
    Route::get('/integrations/telegram', [TelegramIntegrationController::class, 'index'])->name('integrations.telegram.index');
    Route::post('/integrations/telegram', [TelegramIntegrationController::class, 'store'])->name('integrations.telegram.store');
    Route::post('/integrations/telegram/register-webhook', [TelegramIntegrationController::class, 'registerWebhook'])
        ->middleware('throttle:6,1')->name('integrations.telegram.register-webhook');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
