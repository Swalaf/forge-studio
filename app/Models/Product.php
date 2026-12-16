<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class Product extends Model
{
    protected $fillable = [
        'author_id', 'category_id', 'title', 'slug', 'tagline', 'description',
        'price_cents', 'compare_at_price_cents', 'sale_price_cents', 'sale_ends_at', 'extended_price_cents', 'affiliate_pct',
        'support_6m_cents', 'support_12m_cents', 'installation_fee_cents',
        'listing_type', 'acquisition_sale_type', 'acquisition_status', 'asking_price_cents',
        'reserve_price_cents', 'minimum_offer_cents', 'auction_starts_at', 'auction_ends_at',
        'sold_to_user_id', 'sold_at', 'monthly_revenue_cents', 'monthly_profit_cents',
        'monthly_visitors', 'monthly_pageviews', 'business_started_on',
        'status', 'is_studio_original', 'is_featured', 'tech_stack', 'requirements',
        'transfer_assets', 'verified_metrics', 'seller_disclosures', 'transfer_notes',
        'due_diligence_notes', 'demo_url', 'documentation_url', 'demo_credentials', 'repository_url', 'current_version',
        'rating_avg', 'rating_count', 'sales_count', 'view_count', 'published_at',
    ];

    protected $attributes = [
        'affiliate_pct' => 20,
    ];

    protected function casts(): array
    {
        return [
            'sale_ends_at' => 'datetime',
            'tech_stack' => 'array',
            'requirements' => 'array',
            'transfer_assets' => 'array',
            'verified_metrics' => 'array',
            'is_studio_original' => 'boolean',
            'affiliate_pct' => 'integer',
            'is_featured' => 'boolean',
            'auction_starts_at' => 'datetime',
            'auction_ends_at' => 'datetime',
            'sold_at' => 'datetime',
            'business_started_on' => 'date',
            'published_at' => 'datetime',
            'rating_avg' => 'decimal:2',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function soldTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_to_user_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ProductVersion::class)->latest('submitted_at');
    }

    public function media(): HasMany
    {
        return $this->hasMany(ProductMedia::class)->orderBy('sort');
    }

    public function banner(): HasOne
    {
        return $this->hasOne(ProductMedia::class)->where('kind', 'thumbnail');
    }

    public function replaceBanner(UploadedFile $image): ?string
    {
        $previousPath = $this->banner?->path;
        $path = $image->store('products/'.$this->id, 'public');

        if ($path === false) {
            throw new RuntimeException('Unable to store the product image.');
        }

        try {
            $this->banner()->updateOrCreate([], ['kind' => 'thumbnail', 'path' => $path]);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);

            throw $exception;
        }

        $this->unsetRelation('banner');

        return $previousPath;
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class);
    }

    public function acquisitionOffers(): HasMany
    {
        return $this->hasMany(AcquisitionOffer::class)->latest();
    }

    public function acquisitionBids(): HasMany
    {
        return $this->hasMany(AcquisitionBid::class)->orderByDesc('amount_cents');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function savedBy(): HasMany
    {
        return $this->hasMany(SavedItem::class);
    }

    public function isLive(): bool
    {
        return $this->status === 'live';
    }

    public function downloadPath(): string
    {
        return 'products/'.$this->id.'/'.Str::slug(str_replace('.', '-', (string) $this->current_version)).'.zip';
    }

    public function isAcquisition(): bool
    {
        return $this->listing_type === 'acquisition';
    }

    /**
     * Paid support packages on offer, months => price in cents.
     *
     * @return array<int, int>
     */
    public function supportPackages(): array
    {
        if ($this->isAcquisition()) {
            return [];
        }

        return array_filter([6 => (int) $this->support_6m_cents, 12 => (int) $this->support_12m_cents], fn ($cents) => $cents > 0);
    }

    public function offersInstallation(): bool
    {
        return ! $this->isAcquisition() && (int) $this->installation_fee_cents > 0;
    }

    public function isAvailableAcquisition(): bool
    {
        return $this->isAcquisition() && $this->isLive() && $this->acquisition_status === 'available';
    }

    public function acceptsOffers(): bool
    {
        return in_array($this->acquisition_sale_type, ['offer', 'fixed_or_offer'], true);
    }

    public function acceptsBids(): bool
    {
        return $this->acquisition_sale_type === 'auction'
            && $this->auction_starts_at?->isPast()
            && $this->auction_ends_at?->isFuture();
    }

    public function currentBidCents(): ?int
    {
        return $this->acquisitionBids()->where('status', 'active')->max('amount_cents');
    }

    public function minimumBidCents(): int
    {
        $currentBid = $this->currentBidCents();

        if ($currentBid) {
            return $currentBid + 100;
        }

        return $this->reserve_price_cents ?? $this->asking_price_cents ?? $this->price_cents;
    }

    public function scopeLive($query)
    {
        return $query->where('status', 'live');
    }

    public function scopeSoftware(Builder $query): Builder
    {
        return $query->where('listing_type', 'software');
    }

    public function scopeAcquisition(Builder $query): Builder
    {
        return $query->where('listing_type', 'acquisition');
    }

    public function scopeAvailableAcquisition(Builder $query): Builder
    {
        return $query->acquisition()->live()->where('acquisition_status', 'available');
    }

    /**
     * A sale is running when a sale price below the regular price is set and
     * its end time (if any) has not passed. When it ends the regular price
     * comes back on its own.
     */
    public function onSale(): bool
    {
        return $this->sale_price_cents !== null
            && (int) $this->sale_price_cents < (int) $this->price_cents
            && ($this->sale_ends_at === null || $this->sale_ends_at->isFuture());
    }

    /** What a regular licence costs right now (sale price while a sale runs). */
    public function currentPriceCents(): int
    {
        return $this->onSale() ? (int) $this->sale_price_cents : (int) $this->price_cents;
    }

    public function saleDiscountPct(): int
    {
        if (! $this->onSale() || (int) $this->price_cents === 0) {
            return 0;
        }

        return (int) round(100 - ((int) $this->sale_price_cents * 100 / (int) $this->price_cents));
    }

    /** Price before the sale, shown struck through (or the old compare-at price). */
    public function wasPriceCents(): ?int
    {
        if ($this->onSale()) {
            return (int) $this->price_cents;
        }

        return $this->compare_at_price_cents > $this->price_cents ? (int) $this->compare_at_price_cents : null;
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    public function priceFormatted(): string
    {
        return self::money($this->currentPriceCents());
    }

    public function regularPriceFormatted(): string
    {
        return self::money((int) $this->price_cents);
    }

    /** SQL expression for the current price, for sorting by price. */
    public static function currentPriceSql(): string
    {
        return 'CASE WHEN sale_price_cents IS NOT NULL AND sale_price_cents < price_cents AND (sale_ends_at IS NULL OR sale_ends_at > ?) THEN sale_price_cents ELSE price_cents END';
    }

    public function askingPriceFormatted(): string
    {
        return '$'.number_format(($this->asking_price_cents ?? $this->price_cents) / 100, 0);
    }

    public function monthlyRevenueFormatted(): string
    {
        return '$'.number_format(($this->monthly_revenue_cents ?? 0) / 100, 0);
    }

    public function monthlyProfitFormatted(): string
    {
        return '$'.number_format(($this->monthly_profit_cents ?? 0) / 100, 0);
    }
}
