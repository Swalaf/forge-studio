<?php

namespace App\Services\Prospects;

use App\Models\Lead;
use App\Models\OutreachContact;
use App\Models\Prospect;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Finds businesses that published an email address on OpenStreetMap and match
 * one of our pitches, and writes a draft for each. It never contacts anyone.
 */
class ProspectFinder
{
    public function __construct(private ProspectWriter $writer) {}

    /** Returns how many new businesses were added. */
    public function find(): int
    {
        $added = 0;

        foreach ($this->places() as $place) {
            $added += $this->add($place) ? 1 : 0;
        }

        return $added;
    }

    /**
     * @param  array<string, mixed>  $place
     */
    private function add(array $place): bool
    {
        $tags = array_filter((array) ($place['tags'] ?? []), 'is_string');
        $name = Str::limit(Str::squish(strip_tags($tags['name'] ?? '')), 150, '');
        $email = $this->email($tags['contact:email'] ?? $tags['email'] ?? '');
        [$pitch, $category] = $this->match($tags);

        if ($name === '' || ! $email || ! $pitch || ! isset($place['type'], $place['id']) || $this->known($email)) {
            return false;
        }

        $website = $tags['contact:website'] ?? $tags['website'] ?? '';
        $prospect = Prospect::create([
            'app' => config("prospects.pitches.$pitch.app"),
            'pitch' => $pitch,
            'name' => $name,
            'category' => Str::limit($category, 60, ''),
            'city' => Str::limit($tags['addr:city'] ?? $tags['addr:state'] ?? '', 100, '') ?: null,
            'email' => $email,
            'website' => preg_match('#^https?://#i', $website) && strlen($website) <= 300 ? $website : null,
            'source_url' => 'https://www.openstreetmap.org/'.$place['type'].'/'.$place['id'],
        ]);
        $this->writer->pitch($prospect);

        return true;
    }

    /**
     * @param  array<string, string>  $tags
     * @return array{?string, string}
     */
    private function match(array $tags): array
    {
        foreach (config('prospects.pitches') as $key => $pitch) {
            foreach ($pitch['match'] as $rule) {
                [$tag, $value] = explode('=', $rule, 2);

                if (($tags[$tag] ?? null) === $value && $this->writer->available($key)) {
                    return [$key, str_replace('_', ' ', $value === 'yes' ? 'accepts crypto' : $value)];
                }
            }
        }

        return [null, ''];
    }

    /** Listings sometimes hold several addresses; the first is used. */
    private function email(string $value): ?string
    {
        $email = Lead::normalizeEmail(Str::chopStart(trim(preg_split('/[;,\s]+/', trim($value))[0] ?? ''), 'mailto:'));

        return strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** Customers, leads, people who unsubscribed and other contacts are never treated as strangers. */
    private function known(string $email): bool
    {
        return Prospect::where('email', $email)->exists()
            || Lead::where('email', $email)->exists()
            || User::where('email', $email)->exists()
            || OutreachContact::where('email', $email)->exists();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function places(): array
    {
        $country = (string) config('prospects.country');
        throw_unless(preg_match('/^[A-Z]{2}$/', $country), RuntimeException::class, 'PROSPECTS_COUNTRY must be a two-letter country code.');

        $query = "[out:json][timeout:30];area[\"ISO3166-1\"=\"$country\"][admin_level=2]->.a;(nwr(area.a)[\"email\"][\"name\"];nwr(area.a)[\"contact:email\"][\"name\"];);out tags;";

        foreach (config('prospects.servers') as $server) {
            $response = rescue(fn () => Http::withUserAgent('SwiftForge lead finder')->timeout(35)->asForm()->post($server, ['data' => $query]), report: false);

            // A busy server answers 200 with a remark and no places.
            if ($response?->successful() && is_array($response->json('elements')) && ! $response->json('remark')) {
                return $response->json('elements');
            }
        }

        throw new RuntimeException('OpenStreetMap is busy. Try again later.');
    }
}
