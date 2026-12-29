<?php

namespace App\Services\Reviews\Import;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** What can be told from the customer's own words by fixed rules, without guessing. */
class FeedbackReader
{
    private const NUMBERS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5];

    private const OPINION = '/\b(thank(?:s| you)|great|good|nice|awesome|amazing|excellent|perfect\w*|love|loved|like it|best|wonderful|fantastic|superb|brilliant|impress\w*|recommend\w*|happy|satisf\w+|pleased|glad|helpful|works? (?:well|fine|great|now|perfectly)|working (?:well|fine|great|now|perfectly)|worth|easy to|smooth\w*|professional|responsive|well done|good job|bad|poor\w*|terrible|awful|worst|disappoint\w*|useless|waste|refund|broken|not working|doesn\'?t work|does not work|unhappy|slow|difficult|frustrat\w*|stars?|review|rating)\b|[★⭐👍👏😍❤🙏💯🔥]/iu';

    /** @var Collection<int, Product>|null */
    private ?Collection $products = null;

    /** A star rating only when the customer clearly gave one out of five. Praise is never turned into stars. */
    public static function rating(string $text): ?int
    {
        if (preg_match('/\b(if|unless|until|would have|could have|not (?:a |even )?\S{0,6}\s?stars?)\b/iu', $text)) {
            return null;
        }

        $found = [];
        $rest = $text;
        $take = function (string $pattern, callable $value) use (&$found, &$rest): void {
            $rest = preg_replace_callback($pattern, function (array $match) use (&$found, $value): string {
                $found[] = $value($match);

                return ' ';
            }, $rest);
        };

        $take('/(?<![\d.,\/])(\d(?:[.,]\d)?)\s*(?:\/|out of)\s*5(?![\d\/])/iu', fn (array $m) => (float) str_replace(',', '.', $m[1]));
        $take('/\b(one|two|three|four|five)\s+out\s+of\s+five\b/iu', fn (array $m) => self::NUMBERS[strtolower($m[1])]);
        $take('/(?<![\d.,\-–])(\d(?:[.,]\d)?)[\s\-]*(?:stars?\b|★|⭐)/iu', fn (array $m) => (float) str_replace(',', '.', $m[1]));
        $take('/\b(one|two|three|four|five)[\s\-]+stars?\b/iu', fn (array $m) => self::NUMBERS[strtolower($m[1])]);
        $take('/(?:[★⭐]\x{FE0F}?\s*){1,}☆*/u', fn (array $m) => preg_match_all('/[★⭐]/u', $m[0]));

        $found = array_unique(array_map(floatval(...), $found));
        $rating = count($found) === 1 ? reset($found) : null;

        return $rating !== null && $rating >= 1 && $rating <= 5 && floor($rating) === $rating ? (int) $rating : null;
    }

    /** From a rating column: a whole number from 1 to 5, as a number, words or stars. */
    public static function ratingCell(string $cell): ?int
    {
        $cell = trim($cell);

        return preg_match('/^[1-5](?:[.,]0+)?$/', $cell) ? (int) $cell : self::rating($cell);
    }

    /** Whether a chat message looks like an opinion, so greetings and questions do not fill the list. */
    public static function looksLikeFeedback(string $text): bool
    {
        $words = preg_match_all('/[\pL\pN\']+/u', $text);

        return self::rating($text) !== null
            || ($words >= 4 && preg_match(self::OPINION, $text) === 1 && ! preg_match('/^[^.!]*\?\s*$/u', trim($text)));
    }

    /** The only script named in the text, or null when it names none or several. */
    public function product(string $text): ?Product
    {
        $this->products ??= Product::software()->whereIn('status', ['live', 'hidden'])->get(['id', 'title', 'slug', 'status']);

        $matches = $this->products->filter(function (Product $product) use ($text): bool {
            foreach (self::aliases($product) as $alias) {
                if (preg_match('/(?<![\pL\pN])'.$alias.'(?![\pL\pN])/iu', $text)) {
                    return true;
                }
            }

            return false;
        });

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /** @return list<string> patterns for "SwiftDesk", "Swift Desk" and "swift-desk" */
    private static function aliases(Product $product): array
    {
        $name = trim(preg_split('/\s[-–—|:]\s|:\s/u', $product->title)[0]);

        return array_values(array_unique(array_filter(array_map(function (string $value): string {
            $words = preg_split('/[\s\-_]+/u', Str::headline($value), flags: PREG_SPLIT_NO_EMPTY);

            return mb_strlen(implode('', $words)) >= 4 ? implode('[\s\-_]*', array_map(fn (string $word) => preg_quote($word, '/'), $words)) : '';
        }, [$name, $product->slug]))));
    }

    /** Takes out what would identify a person, for the public text and before any AI sees it. */
    public static function anonymise(string $text, ?string $author = null): string
    {
        $text = preg_replace('#https?://\S+|\bwww\.\S+#iu', '[link]', $text);
        $text = preg_replace('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u', '[email]', $text);
        $text = preg_replace('/(?<![\pL\pN])(?:\+|00)?\d(?:[\s().-]*\d){8,14}(?![\pL\pN])/u', '[number]', $text);
        $text = preg_replace('/(?<![\pL\pN])@[\pL\pN_.\-]{3,}/u', '[name]', $text);

        foreach (preg_split('/\s+/u', (string) $author, flags: PREG_SPLIT_NO_EMPTY) as $part) {
            // Only a capitalised name of three letters or more, so ordinary words stay.
            if (mb_strlen($part) >= 3 && preg_match('/^\p{Lu}\pL+$/u', $part)) {
                $text = preg_replace('/(?<![\pL\pN])'.preg_quote($part, '/').'(?![\pL\pN])/u', '[name]', $text);
            }
        }

        return trim($text);
    }

    public static function isPhone(string $value): bool
    {
        return preg_match('/^\+?[\d\s().\-]{8,20}$/', trim($value)) === 1;
    }
}
