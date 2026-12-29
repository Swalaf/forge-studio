<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/** One customer being asked to review one script, with at most three emails. */
class ReviewRequest extends Model
{
    public const STATUSES = ['draft' => 'Not started', 'active' => 'Running', 'done' => 'All sent', 'reviewed' => 'Reviewed', 'stopped' => 'Stopped'];

    protected $fillable = [
        'review_campaign_id', 'product_id', 'license_id', 'customer_id', 'review_id', 'email', 'name', 'phone', 'status',
        'stop_reason', 'sent_count', 'starts_at', 'next_send_at', 'last_sent_at', 'whatsapp_opened_at',
    ];

    protected $attributes = ['status' => 'draft', 'sent_count' => 0];

    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'sent_count' => 'integer',
            'starts_at' => 'datetime',
            'next_send_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'whatsapp_opened_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(ReviewCampaign::class, 'review_campaign_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    /** Personal link that works without signing in. The signature stops anyone guessing another customer's link. */
    public function link(): string
    {
        return URL::signedRoute('reviews.invite', ['reviewRequest' => $this->id]);
    }

    public function stop(string $reason): void
    {
        $this->update(['status' => 'stopped', 'stop_reason' => $reason, 'next_send_at' => null]);
    }

    public function complete(Review $review): void
    {
        $this->update(['status' => 'reviewed', 'review_id' => $review->id, 'next_send_at' => null]);
    }
}
