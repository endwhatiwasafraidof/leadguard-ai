<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\LeadAnalyzerInterface;
use App\Services\AI\DemoLeadAnalyzer;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LeadAnalyzerInterface::class, function (): LeadAnalyzerInterface {
            return match (config('services.ai.driver', 'demo')) {
                default => new DemoLeadAnalyzer(),
            };
        });
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
    }
}