<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The sale end time is typed in the seller's own local time (a datetime-local
 * field). The form also sends the browser's time zone, so the time is stored
 * in UTC and the countdown ends at the right moment for every buyer.
 */
class SaleInput
{
    public static function prepare(Request $request): void
    {
        $price = $request->input('sale_price_cents');
        $ends = trim((string) $request->input('sale_ends_at'));

        if ($price === '' || $price === null) {
            // No sale price means no sale: clear any end time too.
            $request->merge(['sale_price_cents' => null, 'sale_ends_at' => null]);

            return;
        }

        if ($ends === '') {
            $request->merge(['sale_ends_at' => null]);

            return;
        }

        $tz = (string) $request->input('sale_timezone');
        if (! in_array($tz, timezone_identifiers_list(), true)) {
            $tz = (string) config('app.timezone', 'UTC');
        }

        try {
            $utc = CarbonImmutable::parse($ends, $tz)->utc()->format('Y-m-d H:i:s');
            $request->merge(['sale_ends_at' => $utc]);
        } catch (\Throwable) {
            // Leave the raw value for the "date" rule to reject.
        }
    }
}
