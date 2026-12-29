<?php

namespace App\Services\Reviews\Import;

use App\Models\Video;
use App\Models\VideoChannel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** YouTube comments, read by link with an API key or from text copied off the page. */
class YouTubeComments
{
    private const MAX_PAGES = 10;

    private const AGE = '/^\(?(?:edited\s*)?(?:streamed\s*)?\d+\s+(?:second|minute|hour|day|week|month|year)s?\s+ago(?:\s*\(edited\))?\)?$/i';

    /** @return list<array{text: string, author: ?string, contact: ?string, date: ?string, product_id: ?int}> */
    public static function fetch(string $link): array
    {
        $key = config('services.youtube.key') ?: throw new RuntimeException('Reading comments by link needs a YOUTUBE_API_KEY on the server. Paste the comments instead.');
        $video = Video::idFrom($link) ?? throw new RuntimeException('That is not a YouTube video link.');
        $known = Video::where('youtube_id', $video)->first();
        $own = VideoChannel::pluck('youtube_id')->all();
        $found = [];
        $page = null;

        for ($i = 0; $i < self::MAX_PAGES; $i++) {
            try {
                $response = Http::timeout(20)->get('https://www.googleapis.com/youtube/v3/commentThreads', array_filter([
                    'part' => 'snippet', 'videoId' => $video, 'maxResults' => 100, 'textFormat' => 'plainText', 'pageToken' => $page, 'key' => $key,
                ]));
            } catch (ConnectionException) {
                throw new RuntimeException('YouTube did not answer. Try again in a few minutes.');
            }
            if ($response->failed()) {
                throw new RuntimeException('YouTube refused the request: '.Str::limit(strip_tags((string) $response->json('error.message', 'error '.$response->status())), 200));
            }

            foreach ($response->json('items', []) as $item) {
                $comment = $item['snippet']['topLevelComment'] ?? [];
                $snippet = $comment['snippet'] ?? [];
                if (in_array($snippet['authorChannelId']['value'] ?? null, $own, true)) {
                    continue;
                }
                $found[] = [
                    'text' => (string) ($snippet['textOriginal'] ?? $snippet['textDisplay'] ?? ''),
                    'author' => $snippet['authorDisplayName'] ?? null,
                    'contact' => 'https://www.youtube.com/watch?v='.$video.'&lc='.($comment['id'] ?? ''),
                    'date' => isset($snippet['publishedAt']) ? substr($snippet['publishedAt'], 0, 10) : null,
                    'product_id' => $known?->product_id,
                ];
            }

            if (! $page = $response->json('nextPageToken')) {
                break;
            }
        }

        return $found;
    }

    /**
     * Copied comments: "@name", "2 months ago", the text, then a like count and
     * "Reply". The page only gives a rough age, so no date is stored.
     *
     * @return list<array{text: string, author: ?string}>
     */
    public static function pasted(string $text): array
    {
        $lines = array_map(trim(...), preg_split('/\R/u', $text));
        $found = [];
        $current = null;

        foreach ($lines as $index => $line) {
            if (preg_match('/^@[\pL\pN_.\-]{2,}$/u', $line) && preg_match(self::AGE, $lines[$index + 1] ?? '')) {
                $found[] = ['author' => $line, 'text' => ''];
                $current = array_key_last($found);
            } elseif ($current !== null && ! preg_match(self::AGE, $line) && ! preg_match('/^(reply|like|dislike|read more|show less|pinned by .*|translate to .*|\d+ repl(?:y|ies)|\d[\d.,]*[KM]?)$/i', $line)) {
                $found[$current]['text'] = trim($found[$current]['text']."\n".$line);
            }
        }

        if (! $found) {
            // Not in YouTube's layout: one comment per paragraph.
            $found = array_map(fn (string $block) => ['author' => null, 'text' => trim($block)], preg_split('/\R\s*\R/u', trim($text)));
        }

        return array_values(array_filter($found, fn (array $comment) => $comment['text'] !== ''));
    }
}
