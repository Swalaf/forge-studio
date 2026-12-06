<?php

namespace App\Console\Commands;

use App\Models\AndroidBuild;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('android-builds:prune')]
#[Description('Delete old buyer Android app builds and close builds that never finished')]
class PruneAndroidBuilds extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $expired = 0;

        AndroidBuild::where('status', AndroidBuild::READY)
            ->where('completed_at', '<', now()->subDays((int) config('android_builds.keep_days', 7)))
            ->each(function (AndroidBuild $build) use (&$expired) {
                if ($build->apk_path) {
                    Storage::disk('local')->delete($build->apk_path);
                }

                $build->update(['status' => AndroidBuild::EXPIRED, 'apk_path' => null]);
                $expired++;
            });

        $timedOut = 0;

        AndroidBuild::where('status', AndroidBuild::QUEUED)
            ->where('created_at', '<', now()->subMinutes((int) config('android_builds.timeout_minutes', 45)))
            ->each(function (AndroidBuild $build) use (&$timedOut) {
                $build->markFailed('The build did not finish in time. Please try again.');
                $timedOut++;
            });

        $this->info("Expired {$expired} old build(s); closed {$timedOut} build(s) that never finished.");

        return self::SUCCESS;
    }
}
