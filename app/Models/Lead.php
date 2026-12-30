<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Lead extends Model
{
    public const STATUSES = ['new', 'contacted', 'qualified', 'customer', 'lost'];

    protected $fillable = [
        'email', 'name', 'user_id', 'status', 'score', 'tags', 'notes', 'origin',
        'visit_id', 'traffic_source', 'traffic_medium', 'traffic_campaign', 'traffic_content',
        'confirmation_sent_at', 'confirmed_at', 'unsubscribed_at', 'last_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'score' => 'integer',
            'confirmation_sent_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    public function scopeSubscribed(Builder $query): Builder
    {
        return $query->whereNotNull('confirmed_at')->whereNull('unsubscribed_at');
    }

    public function isSubscribed(): bool
    {
        return $this->confirmed_at !== null && $this->unsubscribed_at === null;
    }

    public function emailStatus(): string
    {
        return match (true) {
            $this->unsubscribed_at !== null => 'Unsubscribed',
            $this->confirmed_at !== null => 'Subscribed',
            $this->confirmation_sent_at !== null => 'Waiting to confirm',
            default => 'Not subscribed',
        };
    }

    /** How close they look to buying, from what they have actually done. */
    public function calculateScore(): int
    {
        $score = $this->isSubscribed() ? 10 : 0;
        $score += ServiceRequest::where('contact_email', $this->email)->exists() || Booking::where('email', $this->email)->exists() ? 30 : 0;

        if ($this->user) {
            $score += 10;
            $score += $this->user->orders()->exists() ? 20 : 0;
            $score += $this->user->orders()->where('status', 'paid')->exists() ? 30 : 0;
        }

        return $score;
    }
}
