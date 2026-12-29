<?php

namespace App\Console\Commands;

use App\Services\Growth\OwnerReports;
use Illuminate\Console\Command;

class SendOwnerReports extends Command
{
    protected $signature = 'reports:owner {--weekly : Send the weekly report instead of new urgent alerts}';

    protected $description = 'Email urgent alerts or the weekly report to the admin who asked for them';

    public function handle(OwnerReports $reports): int
    {
        if (! $this->option('weekly')) {
            $this->info($reports->sendNewAlerts().' new alerts sent.');
        } elseif ($admin = $reports->recipient()) {
            $reports->sendWeekly($admin);
            $this->info('Weekly report sent.');
        }

        return self::SUCCESS;
    }
}
