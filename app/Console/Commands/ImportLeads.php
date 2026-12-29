<?php

namespace App\Console\Commands;

use App\Services\Leads\LeadRecorder;
use Illuminate\Console\Command;

class ImportLeads extends Command
{
    protected $signature = 'leads:import';

    protected $description = 'Add existing customers and enquiries to the lead list and refresh every score';

    public function handle(LeadRecorder $leads): int
    {
        $this->info('Added '.$leads->importExisting().' leads.');

        return self::SUCCESS;
    }
}
