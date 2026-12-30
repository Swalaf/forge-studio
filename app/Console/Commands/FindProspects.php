<?php

namespace App\Console\Commands;

use App\Models\ProspectMessage;
use App\Services\Prospects\ProspectFinder;
use App\Support\ProspectSettings;
use Illuminate\Console\Command;
use RuntimeException;

class FindProspects extends Command
{
    protected $signature = 'prospects:find {--now : Search even if the daily search is switched off}';

    protected $description = 'Find businesses that may need one of our apps and write drafts for approval';

    public function handle(ProspectFinder $finder): int
    {
        $waiting = fn () => ProspectMessage::pending()->whereNull('approved_at')->count();

        if (! $this->option('now') && (! ProspectSettings::finding() || $waiting() >= config('prospects.max_waiting'))) {
            $this->info('The daily search is switched off, or enough drafts are waiting.');

            return self::SUCCESS;
        }

        try {
            $this->info('Added '.$finder->find().' businesses.');
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
