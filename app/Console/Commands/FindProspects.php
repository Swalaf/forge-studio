<?php

namespace App\Console\Commands;

use App\Services\Prospects\ProspectFinder;
use App\Support\ProspectSettings;
use Illuminate\Console\Command;
use RuntimeException;

class FindProspects extends Command
{
    protected $signature = 'prospects:find {--now : Search even if the weekly search is switched off}';

    protected $description = 'Find businesses that may need one of our apps and write drafts for approval';

    public function handle(ProspectFinder $finder): int
    {
        if (! $this->option('now') && ! ProspectSettings::finding()) {
            $this->info('The weekly search is switched off.');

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
