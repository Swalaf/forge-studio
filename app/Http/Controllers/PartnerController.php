<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\View\View;

class PartnerController extends Controller
{
    /** The public terms of the affiliate programme. */
    public function __invoke(): View
    {
        return view('partners', [
            'products' => Product::software()->live()->where('affiliate_pct', '>', 0)->get()
                ->sortByDesc(fn (Product $product) => $product->currentPriceCents() * $product->affiliate_pct)->values(),
            'cookieDays' => (int) config('affiliates.cookie_days'),
            'holdDays' => (int) config('affiliates.hold_days'),
        ]);
    }
}
