<?php

namespace App\Services\Blog;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Tells Bing and other IndexNow search engines about a new page. Google does not take part. */
class IndexNow
{
    public function submit(string $url): void
    {
        $key = config('services.indexnow.key');

        if (! $key) {
            return;
        }

        try {
            Http::timeout(15)->post('https://api.indexnow.org/indexnow', [
                'host' => parse_url($url, PHP_URL_HOST), 'key' => $key, 'keyLocation' => url("$key.txt"), 'urlList' => [$url],
            ]);
        } catch (ConnectionException $exception) {
            // The sitemap still lists the page, so a missed notice is not worth failing over.
            report($exception);
        }
    }
}
