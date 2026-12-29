<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\Reviews\MarketplaceStats;
use App\Services\Reviews\ReviewStats;
use Illuminate\Console\Command;

class RefreshReviewStats extends Command
{
    protected $signature = 'reviews:refresh-stats';

    protected $description = 'Recalculate ratings and sales figures from the stored reviews and orders';

    public function handle(): int
    {
        ReviewStats::refreshAll();
        Product::query()->each(fn (Product $product) => MarketplaceStats::refresh($product));
        $this->info('Ratings and sales figures recalculated.');

        return self::SUCCESS;
    }
}
