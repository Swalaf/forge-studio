<?php

use App\Models\Visit;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('android-builds:prune')->daily()->withoutOverlapping();

// Catches Bachs payments whose webhook never arrived.
Schedule::command('orders:reconcile-bachs --days=3')->everyFifteenMinutes()->withoutOverlapping();

// Visit statistics are kept for 400 days.
Schedule::command('model:prune', ['--model' => [Visit::class]])->daily()->withoutOverlapping();

// Sends nothing until an email is switched on in Admin → Email marketing.
Schedule::command('emails:send-due')->everyFifteenMinutes()->withoutOverlapping();

// Writes at most one draft per run, only with an API key. Drafts always wait for approval.
Schedule::command('blog:write-draft')->everyFiveMinutes()->withoutOverlapping(15)->runInBackground();

// Latest videos of the channels added in Admin → YouTube.
Schedule::command('videos:sync')->twiceDaily(6, 18)->withoutOverlapping();

// Each tracked page is opened about once a week.
Schedule::command('backlinks:check')->dailyAt('04:00')->withoutOverlapping();
