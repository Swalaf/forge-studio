<?php

namespace App\Models;

use App\Services\Reviews\MarketplaceStats;
use App\Support\ReviewSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class Product extends Model
{
    /** Prices an admin or author types in dollars on the product form. */
    public const PRICE_FIELDS = ['price_cents', 'extended_price_cents', 'anchor_price_cents', 'sale_price_cents', 'support_6m_cents', 'support_12m_cents', 'installation_fee_cents'];

    protected $fillable = [
        'author_id', 'category_id', 'title', 'slug', 'tagline', 'highlight_title', 'highlight_body', 'description',
        'price_cents', 'compare_at_price_cents', 'promo_starts_at', 'anchor_price_cents', 'anchor_ends_at', 'sale_price_cents', 'sale_ends_at', 'extended_price_cents', 'affiliate_pct',
        'support_6m_cents', 'support_12m_cents', 'installation_fee_cents',
        'listing_type', 'acquisition_sale_type', 'acquisition_status', 'asking_price_cents',
        'reserve_price_cents', 'minimum_offer_cents', 'auction_starts_at', 'auction_ends_at',
        'sold_to_user_id', 'sold_at', 'monthly_revenue_cents', 'monthly_profit_cents',
        'monthly_visitors', 'monthly_pageviews', 'business_started_on',
        'status', 'is_studio_original', 'is_featured', 'tech_stack', 'requirements',
        'transfer_assets', 'verified_metrics', 'seller_disclosures', 'transfer_notes',
        'due_diligence_notes', 'demo_url', 'documentation_url', 'demo_credentials', 'repository_url', 'current_version',
        'rating_avg', 'rating_count', 'sales_count', 'view_count', 'published_at',
        'direct_sales_count', 'direct_sales_note', 'direct_sales_confirmed_at',
    ];

    protected $attributes = [
        'affiliate_pct' => 20,
    ];

    protected function casts(): array
    {
        return [
            'sale_ends_at' => 'datetime',
            'promo_starts_at' => 'datetime',
            'anchor_ends_at' => 'datetime',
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
            'rating_count' => 'integer',
            'sales_count' => 'integer',
            'direct_sales_count' => 'integer',
            'direct_sales_confirmed_at' => 'datetime',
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

    /**
     * Paid orders for this script in the last 30 days, counted from real
     * payments rather than the editable sales figure.
     *
     * @return array{count: int, last_at: ?Carbon}
     */
    public function recentPurchases(): array
    {
        $paidAt = Order::sales()->where('paid_at', '>=', now()->subDays(30))
            ->whereHas('items', fn (Builder $q) => $q->where('product_id', $this->id)->where('kind', 'product'))
            ->latest('paid_at')->pluck('paid_at');

        return ['count' => $paidAt->count(), 'last_at' => $paidAt->first()];
    }

    public function bundles(): BelongsToMany
    {
        return $this->belongsToMany(Bundle::class);
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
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

    /**
     * The demo login split into its parts, however the seller typed it
     * ("Email: a@b.c", "DEMO_ADMIN_EMAIL=a@b.c", "admin:a@b.c").
     * Null when it does not hold one clear email and one clear password.
     *
     * @return array{email: string, password: string}|null
     */
    public function demoLogin(): ?array
    {
        $text = (string) $this->demo_credentials;
        $emails = preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9-]+(?:\.[A-Z0-9-]+)+/i', $text, $email);
        $passwords = preg_match_all('/pass(?:word)?\s*[:=]\s*(\S+)/i', $text, $password);

        return $emails === 1 && $passwords === 1 ? ['email' => $email[0][0], 'password' => $password[1][0]] : null;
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

    /** Shown to buyers once there are enough to mean something. */
    public function salesLabel(): ?string
    {
        return $this->sales_count >= MarketplaceStats::MIN_SHOWN ? number_format($this->sales_count).' sales' : null;
    }

    /** Tells buyers how many of the sales were made directly, before the marketplace existed. */
    public function directSalesLabel(): ?string
    {
        if (! $this->salesLabel() || ! $this->direct_sales_confirmed_at || ! $this->direct_sales_count) {
            return null;
        }

        return ($this->direct_sales_count >= $this->sales_count ? 'All' : number_format($this->direct_sales_count)).' made directly before SwiftForge';
    }

    public function isNewRelease(): bool
    {
        return $this->published_at?->gte(now()->subDays((int) ReviewSettings::get('badges.new_release.days'))) ?? false;
    }

    public function scopeLive($query)
    {
        return $query->where('status', 'live');
    }

    /** Finds a script by its short name, with or without search words after a colon. */
    public function scopeNamed(Builder $query, string ...$names): Builder
    {
        return $query->where(function (Builder $any) use ($names) {
            foreach ($names as $name) {
                $any->orWhere('title', $name)->orWhere('title', 'like', $name.':%');
            }
        });
    }

    /** "SwiftDesk: AI Chatbot Script" is "SwiftDesk". */
    public function shortName(): string
    {
        return trim(Str::before($this->title, ':'));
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
     * Timed pricing runs in up to two stages before the regular price:
     *   1. anchor price (the cheapest) until anchor_ends_at,
     *   2. sale price until sale_ends_at,
     *   3. regular price for good, until the seller sets a new countdown.
     * Nothing runs before promo_starts_at (when set). A stage without an end
     * time lasts until the seller removes it.
     */
    public function pricePhase(): ?string
    {
        if ($this->promo_starts_at && $this->promo_starts_at->isFuture()) {
            return null;
        }

        $regular = (int) $this->price_cents;
        $anchorRunning = $this->anchor_price_cents !== null
            && (int) $this->anchor_price_cents < $regular
            && ($this->anchor_ends_at === null || $this->anchor_ends_at->isFuture());
        if ($anchorRunning) {
            return 'anchor';
        }

        $saleRunning = $this->sale_price_cents !== null
            && (int) $this->sale_price_cents < $regular
            && ($this->sale_ends_at === null || $this->sale_ends_at->isFuture());

        return $saleRunning ? 'sale' : null;
    }

    public function onSale(): bool
    {
        return $this->pricePhase() !== null;
    }

    /** When the current price ends (the countdown target), if it ends. */
    public function priceEndsAt(): ?Carbon
    {
        return match ($this->pricePhase()) {
            'anchor' => $this->anchor_ends_at,
            'sale' => $this->sale_ends_at,
            default => null,
        };
    }

    /** The price that follows when the countdown ends. */
    public function nextPriceCents(): ?int
    {
        return match ($this->pricePhase()) {
            'anchor' => $this->sale_price_cents !== null && (int) $this->sale_price_cents < (int) $this->price_cents
                && ($this->sale_ends_at === null || $this->sale_ends_at->gt($this->anchor_ends_at ?? now()))
                ? (int) $this->sale_price_cents : (int) $this->price_cents,
            'sale' => (int) $this->price_cents,
            default => null,
        };
    }

    /** What a regular licence costs right now. */
    public function currentPriceCents(): int
    {
        return match ($this->pricePhase()) {
            'anchor' => (int) $this->anchor_price_cents,
            'sale' => (int) $this->sale_price_cents,
            default => (int) $this->price_cents,
        };
    }

    public function saleDiscountPct(): int
    {
        if (! $this->onSale() || (int) $this->price_cents === 0) {
            return 0;
        }

        return (int) round(100 - ($this->currentPriceCents() * 100 / (int) $this->price_cents));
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

    /**
     * SQL for the current price (anchor, sale or regular) and its bindings,
     * for sorting by price.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    public static function currentPriceSql(): array
    {
        $now = now();
        $started = '(promo_starts_at IS NULL OR promo_starts_at <= ?)';
        $anchor = 'anchor_price_cents IS NOT NULL AND anchor_price_cents < price_cents AND (anchor_ends_at IS NULL OR anchor_ends_at > ?)';
        $sale = 'sale_price_cents IS NOT NULL AND sale_price_cents < price_cents AND (sale_ends_at IS NULL OR sale_ends_at > ?)';

        return [
            "CASE WHEN {$started} AND {$anchor} THEN anchor_price_cents WHEN {$started} AND {$sale} THEN sale_price_cents ELSE price_cents END",
            [$now, $now, $now, $now],
        ];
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
