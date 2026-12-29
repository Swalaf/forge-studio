<?php

namespace App\Console\Commands;

use App\Services\Leads\SequenceSender;
use Illuminate\Console\Command;

class SendSequenceEmails extends Command
{
    protected $signature = 'emails:send-due';

    protected $description = 'Send the switched-on sequence emails to everyone they are due for';

    public function handle(SequenceSender $sender): int
    {
        $this->info('Queued '.$sender->sendDue().' emails.');

        return self::SUCCESS;
    }
}
