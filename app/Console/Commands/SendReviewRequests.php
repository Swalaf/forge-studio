<?php

namespace App\Console\Commands;

use App\Services\Reviews\ReviewRequester;
use Illuminate\Console\Command;

class SendReviewRequests extends Command
{
    protected $signature = 'reviews:request';

    protected $description = 'Ask new customers for a review and send reminders that are due';

    public function handle(ReviewRequester $requester): int
    {
        $added = $requester->enrol();
        $sent = $requester->sendDue();
        $this->info($added.' customers added, '.$sent.' emails queued.');

        return self::SUCCESS;
    }
}
