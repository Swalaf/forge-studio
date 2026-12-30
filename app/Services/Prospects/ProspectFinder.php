<?php

namespace App\Services\Prospects;

use App\Models\Lead;
use App\Models\OutreachContact;
use App\Models\Prospect;
use App\Models\Setting;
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
    /** How far the rotation through the areas has come. */
    private const NEXT_AREA = 'prospects_next_area';

    /** @var array<string, int> new businesses per pitch in this search */
    private array $found = [];

    public function __construct(private ProspectWriter $writer) {}

    /** Searches the next area and returns how many new businesses were added. */
    public function find(): int
    {
        $areas = $this->areas();
        $next = (int) Setting::get(self::NEXT_AREA, '0') % count($areas);
        [$market, $area] = $areas[$next];
        $this->found = [];

        foreach ($this->places($market, $area) as $place) {
            $this->add($place, $market);
        }

        Setting::put(self::NEXT_AREA, (string) (($next + 1) % count($areas)), 'prospects');

        return array_sum($this->found);
    }

    /**
     * Every area, taking turns between countries so that a big one does not hold up the rest.
     *
     * @return list<array{string, string}>
     */
    private function areas(): array
    {
        $markets = config('prospects.markets');
        $areas = [];

        for ($i = 0; $i < max(array_map(fn (array $market) => count($market['areas']), $markets)); $i++) {
            foreach ($markets as $code => $market) {
                if (isset($market['areas'][$i])) {
                    $areas[] = [$code, $market['areas'][$i]];
                }
            }
        }

        return $areas;
    }

    /**
     * @param  array<string, mixed>  $place
     */
    private function add(array $place, string $market): void
    {
        $tags = array_filter((array) ($place['tags'] ?? []), 'is_string');
        $name = Str::limit(Str::squish(strip_tags($tags['name'] ?? '')), 150, '');
        $email = $this->email($tags['contact:email'] ?? $tags['email'] ?? '');
        [$pitch, $category] = $this->match($tags, $market);

        if ($name === '' || ! $email || ! $pitch || ! isset($place['type'], $place['id']) || ($this->found[$pitch] ?? 0) >= config('prospects.max_new_per_pitch') || $this->known($email)) {
            return;
        }

        $website = $tags['contact:website'] ?? $tags['website'] ?? '';
        $prospect = Prospect::create([
            'app' => config("prospects.pitches.$pitch.app"),
            'pitch' => $pitch,
            'name' => $name,
            'category' => Str::limit($category, 60, ''),
            'country' => $market,
            'city' => Str::limit($tags['addr:city'] ?? $tags['addr:state'] ?? '', 100, '') ?: null,
            'email' => $email,
            'website' => preg_match('#^https?://#i', $website) && strlen($website) <= 300 ? $website : null,
            'source_url' => 'https://www.openstreetmap.org/'.$place['type'].'/'.$place['id'],
        ]);
        $this->writer->pitch($prospect);
        $this->found[$pitch] = ($this->found[$pitch] ?? 0) + 1;
    }

    /**
     * @param  array<string, string>  $tags
     * @return array{?string, string}
     */
    private function match(array $tags, string $market): array
    {
        // Branches of a chain cannot decide to buy software.
        if (isset($tags['brand']) || isset($tags['brand:wikidata'])) {
            return [null, ''];
        }

        foreach ($this->pitches($market) as $key => $pitch) {
            foreach ($pitch['match'] as $rule) {
                [$tag, $value] = explode('=', $rule, 2);

                if (($tags[$tag] ?? null) === $value && $this->writer->available($key)) {
                    return [$key, str_replace('_', ' ', $value === 'yes' ? 'accepts crypto' : $value)];
                }
            }
        }

        return [null, ''];
    }

    /**
     * The pitches used in a country, without the businesses we skip there.
     *
     * @return array<string, array<string, mixed>>
     */
    private function pitches(string $market): array
    {
        $pitches = array_filter(config('prospects.pitches'), fn (array $pitch) => in_array($market, $pitch['markets'] ?? [$market], true));

        return array_map(fn (array $pitch) => ['match' => array_values(array_diff($pitch['match'], config("prospects.markets.$market.skip", [])))] + $pitch, $pitches);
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
    private function places(string $market, string $area): array
    {
        $rules = [];

        foreach ($this->pitches($market) as $pitch) {
            foreach ($pitch['match'] as $rule) {
                [$tag, $value] = explode('=', $rule, 2);
                $rules[$tag][$value] = $value;
            }
        }

        $level = str_contains($area, '-') ? 'ISO3166-2' : 'ISO3166-1';
        $query = "[out:json][timeout:30];area[\"$level\"=\"$area\"]->.a;(";

        foreach ($rules as $tag => $values) {
            $query .= "nwr(area.a)[\"$tag\"~\"^(".implode('|', $values).')$"][~"^(contact:)?email$"~"."]["name"];';
        }

        $query .= ');out tags;';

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
