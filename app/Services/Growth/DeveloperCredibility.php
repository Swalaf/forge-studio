<?php

namespace App\Services\Growth;

use App\Models\Video;
use App\Models\VideoChannel;
use App\Support\ReviewSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * What the homepage says about the team. Every figure comes from YouTube or
 * our own records; one that cannot be read is left out, never estimated.
 */
class DeveloperCredibility
{
    private const CACHE_KEY = 'credibility.youtube';

    /** @return array{youtube_url: string, facts: list<array{value: string, label: string}>, demos: Collection<int, Video>, tutorials: Collection<int, Video>} */
    public function all(): array
    {
        $tutorial = fn (Video $video) => preg_match('/\b(install|installation|setup|set up|how to|tutorial|guide)\b/i', $video->title) === 1;
        $videos = Video::whereNotNull('published_at')->with('product')->orderByRaw('product_id is null')->latest('published_at')->limit(60)->get();
        $tutorials = $videos->filter($tutorial)->take(1)->values();

        return [
            'youtube_url' => (string) ReviewSettings::get('youtube_url'),
            'facts' => $this->facts(),
            'tutorials' => $tutorials,
            'demos' => $videos->reject($tutorial)->take(3 - $tutorials->count())->values(),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private function facts(): array
    {
        $youtube = Cache::get(self::CACHE_KEY, []);
        $facts = [];

        if ($since = $youtube['since'] ?? null) {
            $facts[] = ['value' => $since, 'label' => 'On YouTube since'];
        }
        if ($videos = $youtube['videos'] ?? null) {
            $facts[] = ['value' => number_format($videos), 'label' => 'Videos published'];
        }
        if ($views = $youtube['views'] ?? null) {
            $facts[] = ['value' => number_format($views), 'label' => 'YouTube views'];
        }
        if ($subscribers = $youtube['subscribers'] ?? null) {
            $facts[] = ['value' => number_format($subscribers), 'label' => 'Subscribers'];
        }

        return $facts;
    }

    /** The video feed names the day the channel was opened. */
    public static function started(string $channelId, string $date): void
    {
        if ($channelId === VideoChannel::idFrom((string) ReviewSettings::get('youtube_url')) && preg_match('/^\d{4}(?=-)/', $date, $match)) {
            Cache::put(self::CACHE_KEY, ['since' => $match[0]] + Cache::get(self::CACHE_KEY, []), now()->addDays(30));
        }
    }

    /**
     * Runs from the schedule, so no visitor waits for YouTube. The totals need
     * a YOUTUBE_API_KEY; the start year comes with the videos, see started().
     */
    public function refresh(): void
    {
        $id = VideoChannel::idFrom((string) ReviewSettings::get('youtube_url'));

        if (! $id) {
            return;
        }

        $found = Cache::get(self::CACHE_KEY, []);

        try {
            if ($key = config('services.youtube.key')) {
                $channel = Http::timeout(15)->get('https://www.googleapis.com/youtube/v3/channels', ['part' => 'statistics', 'id' => $id, 'key' => $key])->json('items.0.statistics');
                if (is_array($channel)) {
                    $found['videos'] = (int) ($channel['videoCount'] ?? 0);
                    $found['views'] = (int) ($channel['viewCount'] ?? 0);
                    $found['subscribers'] = ($channel['hiddenSubscriberCount'] ?? false) ? null : (int) ($channel['subscriberCount'] ?? 0);
                }
            }
        } catch (ConnectionException) {
            // Keep the last known figures until the next run.
        }

        Cache::put(self::CACHE_KEY, $found, now()->addDays(30));
    }
}
