<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\LeadAnalyzerInterface;
use App\Contracts\PaymentGatewayInterface;
use App\Services\AI\DemoLeadAnalyzer;
use App\Services\Billing\DemoPaymentGateway;
use App\Services\Billing\YooKassaPaymentGateway;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGatewayInterface::class, function (): PaymentGatewayInterface {
            return match (config('services.billing.driver', 'demo')) {
                'demo' => new DemoPaymentGateway,
                'yookassa' => new YooKassaPaymentGateway,
                default => throw new \RuntimeException('Unknown billing driver.'),
            };
        });
        $this->app->bind(LeadAnalyzerInterface::class, function (): LeadAnalyzerInterface {
            return match (config('services.ai.driver', 'demo')) {
                default => new DemoLeadAnalyzer,
            };
        });
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
    }
}
