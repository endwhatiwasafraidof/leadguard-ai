<?php

declare(strict_types=1);

use App\Actions\Telegram\RecoverManagerDeliveriesAction;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('telegram:recover-deliveries', function (RecoverManagerDeliveriesAction $recover): void {
    $recover->execute();
})->purpose('Expire abandoned manager sends and enqueue ready notifications');

Schedule::command('telegram:recover-deliveries')->everyMinute();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
