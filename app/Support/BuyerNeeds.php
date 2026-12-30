<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Collection;

/** What people come here to do, and the script that does it. Shown on the home page while that script is on sale. */
class BuyerNeeds
{
    /** Script title => [what the buyer wants, who it is for] */
    private const ALL = [
        'SwiftDesk' => ['Answer customers day and night', 'Shops, clinics, hotels, salons and agencies'],
        'SwiftLms' => ['Sell your courses online', 'Coaches, tutors, schools and creators'],
        'Minimail' => ['Email your list with no monthly fee', 'Small businesses, bloggers and agencies'],
        'swiftcart' => ['Open your own online store', 'Merchants, makers and web agencies'],
        'bulksend' => ['Start an SMS business', 'Resellers, agencies and software founders'],
        'swiftsms' => ['Send texts from your own app', 'Developers, support teams and local services'],
    ];

    /**
     * @return Collection<int, array{want: string, who: string, product: Product}>
     */
    public static function live(): Collection
    {
        $products = Product::software()->live()->whereIn('title', array_keys(self::ALL))->get()->keyBy(fn (Product $product) => mb_strtolower($product->title));

        return collect(self::ALL)
            ->map(fn (array $need, string $title) => ['want' => $need[0], 'who' => $need[1], 'product' => $products->get(mb_strtolower($title))])
            ->filter(fn (array $need) => $need['product'] !== null)->values();
    }
}
