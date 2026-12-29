<?php

namespace App\Models;

use App\Services\Reviews\ReviewStats;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Review extends Model
{
    /** Optional scores next to the overall rating. Each has a rating_* column. */
    public const CATEGORIES = [
        'code_quality' => 'Code quality',
        'support' => 'Customer support',
        'documentation' => 'Documentation',
        'installation' => 'Ease of installation',
        'features' => 'Feature availability',
        'customisation' => 'Customisation flexibility',
        'value' => 'Value for money',
        'experience' => 'Overall experience',
    ];

    /** Where a review came from, as shown to buyers. */
    public const SOURCES = [
        'purchase' => 'Bought on SwiftForge',
        'licence' => 'Licence holder',
        'invite' => 'Invited customer',
        'whatsapp' => 'From WhatsApp',
        'youtube' => 'From YouTube',
        'support' => 'From a support conversation',
        'csv' => 'Earlier customer feedback',
        'manual' => 'Earlier customer feedback',
    ];

    /** Written by the customer on this site, so they may count in search results. */
    public const WRITTEN_HERE = ['purchase', 'licence', 'invite'];

    public const STATUSES = ['pending' => 'Waiting', 'published' => 'Published', 'rejected' => 'Rejected'];

    /** The only grounds for rejecting. A low rating is not one of them. */
    public const REJECT_REASONS = [
        'spam' => 'Spam or advertising',
        'abusive' => 'Abusive or hateful language',
        'private' => 'Contains private information',
        'off_topic' => 'Not about this product',
        'duplicate' => 'Duplicate of another review',
        'not_genuine' => 'Not written by a real customer',
        'withdrawn' => 'Customer asked to remove it',
    ];

    protected $fillable = [
        'product_id', 'customer_id', 'rating', 'title', 'body', 'status', 'reply_body', 'replied_at',
        'display_name', 'avatar_path', 'country', 'product_version', 'source', 'is_verified', 'license_id',
        'original_body', 'reviewed_on', 'is_featured', 'flag_reason', 'moderation_reason', 'moderation_note',
        'moderated_by', 'moderated_at', 'published_at', 'edited_at',
        'rating_code_quality', 'rating_support', 'rating_documentation', 'rating_installation',
        'rating_features', 'rating_customisation', 'rating_value', 'rating_experience',
    ];

    protected $attributes = ['status' => 'published', 'source' => 'purchase', 'is_verified' => false];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_verified' => 'boolean',
            'is_featured' => 'boolean',
            'helpful_count' => 'integer',
            'open_reports_count' => 'integer',
            'reviewed_on' => 'date',
            'replied_at' => 'datetime',
            'moderated_at' => 'datetime',
            'published_at' => 'datetime',
            'edited_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Review $review): void {
            $review->fingerprint = self::fingerprintOf((string) $review->body);
            if ($review->status === 'published') {
                $review->published_at ??= now();
            }
        });
        static::saved(function (Review $review): void {
            ReviewStats::refresh($review->product_id);
            if ($review->wasChanged('product_id')) {
                ReviewStats::refresh((int) $review->getOriginal('product_id'));
            }
        });
        static::deleted(fn (Review $review) => ReviewStats::refresh($review->product_id));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(ReviewMedia::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(ReviewVote::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ReviewReport::class);
    }

    public function importRow(): HasOne
    {
        return $this->hasOne(ReviewImportRow::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function needsReply(): bool
    {
        return $this->reply_body === null;
    }

    /** Feedback without a rating from the customer never gets one from us. */
    public function isTestimonial(): bool
    {
        return $this->rating === null;
    }

    public function isImported(): bool
    {
        return ! in_array($this->source, self::WRITTEN_HERE, true);
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? 'Customer feedback';
    }

    public function authorName(): string
    {
        return $this->display_name ?: ($this->customer ? self::shortName($this->customer->name) : 'Customer');
    }

    public function authorInitials(): string
    {
        preg_match_all('/(?<![\pL\pN])[\pL\pN]/u', $this->authorName(), $matches);

        return mb_strtoupper(implode('', array_slice($matches[0], 0, 2))) ?: '★';
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    /** When the customer said it. Imported feedback without a known date shows none. */
    public function shownDate(): ?Carbon
    {
        return $this->reviewed_on ?? ($this->isImported() ? null : $this->created_at);
    }

    /**
     * @return array<string, int> category label => score
     */
    public function categoryScores(): array
    {
        $scores = [];
        foreach (self::CATEGORIES as $key => $label) {
            if ($score = $this->getAttribute('rating_'.$key)) {
                $scores[$label] = (int) $score;
            }
        }

        return $scores;
    }

    /** "Ada Obi" becomes "Ada O.", so buyers are not published in full by default. */
    public static function shortName(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string) $name), flags: PREG_SPLIT_NO_EMPTY);

        if (! $parts || preg_match('/[@\d]/', $parts[0])) {
            return 'Customer';
        }

        return Str::limit($parts[0], 40, '').(count($parts) > 1 ? ' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.' : '');
    }

    /** The same words give the same value, whatever the case, spacing or punctuation. */
    public static function fingerprintOf(string $body): string
    {
        return sha1(preg_replace('/[^\pL\pN]+/u', '', mb_strtolower($body)));
    }
}
