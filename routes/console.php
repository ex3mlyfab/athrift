<?php

use App\Jobs\ProcessRecurringDebits;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('app:send-repayment-reminders')->dailyAt('08:00');

Schedule::job(new ProcessRecurringDebits)->dailyAt('00:01');

Schedule::command('athrift:reconcile')->dailyAt('02:00');

Schedule::command('savings:credit-interest')->monthlyOn(1, '00:15');

Schedule::command('executives:sync-status')->dailyAt('00:05');
