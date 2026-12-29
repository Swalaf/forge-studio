<?php

namespace App\Services\YouTube;

use App\Models\Video;
use App\Models\VideoChannel;
use App\Services\Growth\DeveloperCredibility;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;

/**
 * Reads YouTube's public channel feed, which needs no account or key. It
 * lists only the latest videos, so older ones are added by their link.
 */
class VideoFeed
{
    /** @return int How many new videos were found. */
    public function sync(VideoChannel $channel): int
    {
        try {
            $feed = $this->read($channel);
        } catch (RuntimeException $exception) {
            $channel->forceFill(['sync_error' => $exception->getMessage()])->save();

            throw $exception;
        }

        $new = 0;

        foreach ($feed->entry as $entry) {
            $id = (string) $entry->children('yt', true)->videoId;

            if (Video::idFrom($id) === null) {
                continue;
            }

            $media = $entry->children('media', true)->group;
            $views = (string) $media->community->statistics?->attributes()->views;
            $video = Video::updateOrCreate(['youtube_id' => $id], [
                'video_channel_id' => $channel->id,
                'title' => Str::limit((string) $entry->title, 200, ''),
                'description' => (string) $media->description,
                'views' => is_numeric($views) ? (int) $views : null,
                'published_at' => Carbon::parse((string) $entry->published)->utc(),
            ]);
            $new += $video->wasRecentlyCreated ? 1 : 0;
        }

        DeveloperCredibility::started($channel->youtube_id, (string) $feed->published);
        $channel->forceFill(['name' => Str::limit((string) $feed->title, 150, ''), 'synced_at' => now(), 'sync_error' => null])->save();

        return $new;
    }

    /** The title of a single public video, or null when YouTube does not know it. */
    public function title(string $youtubeId): ?string
    {
        try {
            $title = Http::timeout(15)->get('https://www.youtube.com/oembed', ['format' => 'json', 'url' => 'https://www.youtube.com/watch?v='.$youtubeId])->json('title');
        } catch (ConnectionException) {
            return null;
        }

        return is_string($title) && $title !== '' ? Str::limit($title, 200, '') : null;
    }

    private function read(VideoChannel $channel): SimpleXMLElement
    {
        try {
            $response = Http::timeout(20)->retry(3, 1000, throw: false)->get('https://www.youtube.com/feeds/videos.xml', ['channel_id' => $channel->youtube_id]);
        } catch (ConnectionException) {
            throw new RuntimeException('YouTube did not answer. It will be tried again later.');
        }

        if ($response->failed()) {
            throw new RuntimeException('YouTube returned error '.$response->status().' for this channel. Check the channel ID if this keeps happening.');
        }

        $feed = simplexml_load_string($response->body(), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $feed instanceof SimpleXMLElement && $feed->getName() === 'feed'
            ? $feed : throw new RuntimeException('YouTube sent something unexpected. It will be tried again later.');
    }
}
