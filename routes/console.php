<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('android-builds:prune')->daily()->withoutOverlapping();

// Catches Bachs payments whose webhook never arrived.
Schedule::command('orders:reconcile-bachs --days=3')->everyFifteenMinutes()->withoutOverlapping();
