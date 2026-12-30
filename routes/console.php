<?php

use App\Models\Setting;
use App\Models\Visit;
use App\Services\Growth\CommandCentre;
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

// Lets the command centre notice when scheduled tasks stop.
Schedule::call(fn () => Setting::put(CommandCentre::HEARTBEAT_SETTING, now()->toDateTimeString(), 'system'))->name('scheduler-heartbeat')->everyFiveMinutes();

// Both go only to the admin who switched them on. 07:00 UTC is 08:00 in Lagos.
Schedule::command('reports:owner')->hourlyAt(10)->withoutOverlapping();
Schedule::command('reports:owner --weekly')->weeklyOn(1, '07:00')->withoutOverlapping();

// Calls booked on the site: one reminder to each side, within the hour before.
Schedule::command('calls:remind')->everyFiveMinutes()->withoutOverlapping();

// Asks nobody until review requests are switched on in Admin → Review requests, or a campaign is started there.
Schedule::command('reviews:request')->everyFifteenMinutes()->withoutOverlapping();

// Ratings and sales are updated as things happen; this repairs anything that was missed.
Schedule::command('reviews:refresh-stats')->dailyAt('03:30')->withoutOverlapping();

// Imports, their AI checks and review emails. One short run a minute needs no separate worker on the server.
Schedule::command('queue:work --queue=reviews --stop-when-empty --max-time=50 --timeout=80 --memory=192')->everyMinute()->withoutOverlapping(5)->runInBackground();

// Looks for businesses only when switched on in Admin → Business leads. It writes drafts and contacts nobody.
Schedule::command('prospects:find')->weeklyOn(0, '05:00')->withoutOverlapping();

// One approved message at a time, on weekdays, up to the daily limit. Sends nothing until switched on there.
Schedule::command('prospects:send')->everyTenMinutes()->withoutOverlapping();
