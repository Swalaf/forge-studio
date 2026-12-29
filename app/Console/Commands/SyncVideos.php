<?php

namespace App\Console\Commands;

use App\Models\VideoChannel;
use App\Services\YouTube\VideoFeed;
use Illuminate\Console\Command;
use RuntimeException;

class SyncVideos extends Command
{
    protected $signature = 'videos:sync';

    protected $description = 'Read the latest videos of the YouTube channels added in admin';

    public function handle(VideoFeed $feed): int
    {
        $failed = false;

        foreach (VideoChannel::orderBy('id')->get() as $channel) {
            try {
                $this->info(($channel->name ?? $channel->youtube_id).': '.$feed->sync($channel).' new');
            } catch (RuntimeException $exception) {
                $failed = true;
                $this->error(($channel->name ?? $channel->youtube_id).': '.$exception->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
