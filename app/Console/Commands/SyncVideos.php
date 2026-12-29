<?php

namespace App\Console\Commands;

use App\Models\VideoChannel;
use App\Services\Growth\DeveloperCredibility;
use App\Services\YouTube\VideoFeed;
use Illuminate\Console\Command;
use RuntimeException;

class SyncVideos extends Command
{
    protected $signature = 'videos:sync {--add= : Channel ID or address to add first}';

    protected $description = 'Read the latest videos of the YouTube channels added in admin';

    public function handle(VideoFeed $feed, DeveloperCredibility $credibility): int
    {
        if ($this->option('add')) {
            $id = VideoChannel::idFrom((string) $this->option('add'));
            if (! $id) {
                $this->error('That is not a channel ID. It starts with UC and has 24 characters.');

                return self::FAILURE;
            }
            VideoChannel::firstOrCreate(['youtube_id' => $id]);
        }

        $credibility->refresh();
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
