<?php

namespace App\Services;

use App\Models\Product;

/**
 * Splits support and installation fees the same way as a script sale
 * (owner's share vs platform commission), with no affiliate cut.
 */
class RevenueSplit
{
    /**
     * @return array{commission_cents: int, author_share_cents: int}
     */
    public static function fees(Product $product, int $cents): array
    {
        $authorPct = $product->is_studio_original ? 0 : (int) $product->author->commission_pct;
        $author = (int) round($cents * $authorPct / 100);

        return ['commission_cents' => $cents - $author, 'author_share_cents' => $author];
    }
}
