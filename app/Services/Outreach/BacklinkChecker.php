<?php

namespace App\Services\Outreach;

use App\Models\Backlink;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Opens a page and looks for a link to our site.
 */
class BacklinkChecker
{
    private const MAX_REDIRECTS = 4;

    public function check(Backlink $backlink): void
    {
        $backlink->checked_at = now();

        try {
            $response = $this->open($backlink->page_url);
        } catch (RuntimeException $exception) {
            // A site that is down or blocks us says nothing about the link itself.
            $backlink->forceFill(['status' => 'unknown', 'check_error' => $exception->getMessage()])->save();

            return;
        }

        $link = $this->findLink($response);

        if ($link) {
            $backlink->forceFill($link + [
                'status' => 'live', 'check_error' => null, 'lost_at' => null,
                'live_since' => $backlink->live_since ?? now(),
            ])->save();

            return;
        }

        $wasLive = $backlink->live_since !== null;
        $backlink->forceFill([
            'status' => $wasLive ? 'lost' : 'waiting', 'check_error' => null,
            'lost_at' => $wasLive ? ($backlink->lost_at ?? now()) : null,
        ])->save();
    }

    /**
     * @return array{target_url: string, anchor: string, is_followed: bool}|null
     */
    private function findLink(Response $response): ?array
    {
        if (in_array($response->status(), [404, 410], true) || trim($response->body()) === '') {
            return null;
        }

        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->body(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $robots = Str::lower($response->header('X-Robots-Tag'));

        foreach ($xpath->query('//meta[translate(@name, "ROBTS", "robts")="robots"]/@content') as $content) {
            $robots .= ','.Str::lower($content->nodeValue);
        }

        $pageFollows = ! preg_match('/\b(nofollow|none)\b/', $robots);
        $found = null;

        foreach ($xpath->query('//a[@href]') as $anchor) {
            /** @var DOMElement $anchor */
            $href = trim($anchor->getAttribute('href'));

            if (! $this->isOurs($href)) {
                continue;
            }

            $rel = preg_split('/\s+/', Str::lower($anchor->getAttribute('rel')));
            $link = [
                'target_url' => Str::limit($href, 500, ''),
                'anchor' => Str::limit(Str::squish($anchor->textContent), 300, '') ?: '(image)',
                'is_followed' => $pageFollows && ! array_intersect($rel, ['nofollow', 'ugc', 'sponsored']),
            ];

            // A page can link to us several times; a followed link counts most.
            if ($link['is_followed']) {
                return $link;
            }
            $found ??= $link;
        }

        return $found;
    }

    private function isOurs(string $href): bool
    {
        $host = Str::chopStart(Str::lower((string) parse_url($href, PHP_URL_HOST)), 'www.');

        return $host !== '' && $host === Str::chopStart(Str::lower((string) parse_url((string) config('app.url'), PHP_URL_HOST)), 'www.');
    }

    /** Follows redirects itself, so that each address is checked before it is opened. */
    private function open(string $url): Response
    {
        for ($i = 0; $i <= self::MAX_REDIRECTS; $i++) {
            $this->assertPublic($url);

            try {
                $response = Http::timeout(20)->connectTimeout(8)->withoutRedirecting()
                    ->withUserAgent('Mozilla/5.0 (compatible; LinkCheck/1.0)')->accept('text/html')->get($url);
            } catch (ConnectionException) {
                throw new RuntimeException('The site did not answer.');
            }

            if ($response->redirect() && $response->header('Location') !== '') {
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($response->header('Location')));

                continue;
            }
            if ($response->failed() && ! in_array($response->status(), [404, 410], true)) {
                throw new RuntimeException('The site answered with error '.$response->status().'. It may block automatic checks, so open the page yourself.');
            }

            return $response;
        }

        throw new RuntimeException('The page redirects too many times.');
    }

    /** Never opens addresses inside our own network. */
    private function assertPublic(string $url): void
    {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');

        if (! preg_match('#^https?://#i', $url) || $host === '') {
            throw new RuntimeException('This is not a web address.');
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);

        if ($addresses === []) {
            throw new RuntimeException('This site could not be found.');
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('This address is not on the public internet.');
            }
        }
    }

    /**
     * @return list<string>
     */
    protected function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records))) ?: (@gethostbynamel($host) ?: []);
    }
}
