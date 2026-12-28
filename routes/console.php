<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('core:purge-idempotency-keys')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('core:purge-temp-files')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('identity:prune-otps')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('approvals:daily-digest')
    ->dailyAt('08:00')
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('core:relock-periods')
    ->everyFifteenMinutes()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('notifications:release-quiet-hours')
    ->everyFifteenMinutes()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('import-export:purge-expired')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('import-export:purge-old-rows')
    ->dailyAt('02:30')
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('document:purge-prerendered')
    ->dailyAt('03:15')
    ->onOneServer()
    ->withoutOverlapping();
