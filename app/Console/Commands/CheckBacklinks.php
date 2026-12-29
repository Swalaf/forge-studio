<?php

namespace App\Console\Commands;

use App\Models\Backlink;
use App\Services\Outreach\BacklinkChecker;
use Illuminate\Console\Command;

class CheckBacklinks extends Command
{
    protected $signature = 'backlinks:check';

    protected $description = 'Check whether tracked pages still link to us (each page about once a week)';

    public function handle(BacklinkChecker $checker): int
    {
        $due = Backlink::where(fn ($query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', now()->subDays(6)))->oldest('checked_at')->limit(50)->get();
        $due->each(fn (Backlink $backlink) => $checker->check($backlink));
        $this->info("Checked {$due->count()} pages.");

        return self::SUCCESS;
    }
}
