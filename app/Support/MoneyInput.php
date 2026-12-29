<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Prices are typed in dollars and stored as whole cents. The money-field
 * component posts them as usd[price_cents]; this turns them into price_cents.
 */
class MoneyInput
{
    /** @param  list<string>  $fields */
    public static function prepare(Request $request, array $fields): void
    {
        $rules = [];
        $names = [];
        foreach ($fields as $field) {
            $rules['usd.'.$field] = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:10000000'];
            $names['usd.'.$field] = str($field)->beforeLast('_cents')->replace('_', ' ')->toString();
        }
        $request->validate($rules, [], $names);

        foreach ($fields as $field) {
            if ($request->has('usd.'.$field)) {
                $amount = $request->input('usd.'.$field);
                $request->merge([$field => $amount === null || $amount === '' ? null : (int) round((float) $amount * 100)]);
            }
        }
    }

    public static function dollars(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, '.', '');
    }
}
