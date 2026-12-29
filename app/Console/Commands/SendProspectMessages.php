<?php

namespace App\Console\Commands;

use App\Services\Prospects\ProspectSender;
use Illuminate\Console\Command;

class SendProspectMessages extends Command
{
    protected $signature = 'prospects:send';

    protected $description = 'Send the next approved message to a business, and draft reminders that are due';

    public function handle(ProspectSender $sender): int
    {
        $drafted = $sender->draftFollowUps();
        $sent = $sender->sendNext();
        $this->info(($sent ? 'Sent 1 message.' : 'Nothing sent.')." Drafted $drafted reminders.");

        return self::SUCCESS;
    }
}
