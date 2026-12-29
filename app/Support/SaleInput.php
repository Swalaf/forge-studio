<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Countdown pricing fields on the product forms: an optional start time, an
 * anchor price (first, cheapest stage) and a sale price (second stage), each
 * with an end time. Times are typed in the seller's local time; the form also
 * sends the browser's time zone so they are stored in UTC.
 */
class SaleInput
{
    private const TIMES = ['promo_starts_at', 'anchor_ends_at', 'sale_ends_at'];

    public static function prepare(Request $request): void
    {
        $merge = [];
        foreach (['anchor' => 'anchor_ends_at', 'sale' => 'sale_ends_at'] as $stage => $endField) {
            $price = $request->input("{$stage}_price_cents");
            if ($price === '' || $price === null) {
                // No price for a stage means that stage is off: clear its end time too.
                $merge["{$stage}_price_cents"] = null;
                $merge[$endField] = null;
            }
        }
        $request->merge($merge);

        if ($request->input('anchor_price_cents') === null && $request->input('sale_price_cents') === null) {
            $request->merge(['promo_starts_at' => null]);
        }

        $tz = (string) $request->input('sale_timezone');
        if (! in_array($tz, timezone_identifiers_list(), true)) {
            $tz = (string) config('app.timezone', 'UTC');
        }

        foreach (self::TIMES as $field) {
            $value = trim((string) $request->input($field));
            if ($value === '') {
                $request->merge([$field => null]);

                continue;
            }
            try {
                $request->merge([$field => self::toUtc($value, $tz)]);
            } catch (\Throwable) {
                // Leave the raw value for the "date" rule to reject.
            }
        }
    }

    public static function toUtc(string $local, string $tz): string
    {
        return CarbonImmutable::parse($local, $tz)->utc()->format('Y-m-d H:i:s');
    }

    /** Validation rules for the countdown fields. */
    public static function rules(Request $request): array
    {
        $sale = ['nullable', 'integer', 'min:0', 'lt:price_cents'];
        if ($request->filled('anchor_price_cents')) {
            $sale[] = 'gt:anchor_price_cents';
        }
        $saleEnds = ['nullable', 'date', 'after:now'];
        if ($request->filled('anchor_ends_at')) {
            $saleEnds[] = 'after:anchor_ends_at';
        }

        return [
            'promo_starts_at' => ['nullable', 'date'],
            'anchor_price_cents' => ['nullable', 'integer', 'min:0', 'lt:price_cents'],
            'anchor_ends_at' => ['nullable', 'date', 'after:now'],
            'sale_price_cents' => $sale,
            'sale_ends_at' => $saleEnds,
        ];
    }

    public static function messages(): array
    {
        return [
            'anchor_price_cents.lt' => 'The anchor price must be lower than the regular price.',
            'sale_price_cents.lt' => 'The sale price must be lower than the regular price.',
            'sale_price_cents.gt' => 'The sale price must be higher than the anchor price (the anchor price is the cheapest stage).',
            'sale_ends_at.after' => 'The sale must end after the anchor price ends.',
        ];
    }
}
