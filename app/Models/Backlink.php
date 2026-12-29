<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A page on another site that links to us, or that we hope will. */
class Backlink extends Model
{
    public const STATUSES = ['waiting' => 'No link yet', 'live' => 'Live', 'lost' => 'Lost', 'unknown' => 'Could not check'];

    protected $fillable = ['page_url', 'outreach_contact_id'];

    protected $attributes = ['status' => 'waiting'];

    protected static function booted(): void
    {
        static::saving(fn (Backlink $backlink) => $backlink->page_hash = self::hash($backlink->page_url));
    }

    protected function casts(): array
    {
        return ['is_followed' => 'boolean', 'checked_at' => 'datetime', 'live_since' => 'datetime', 'lost_at' => 'datetime'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(OutreachContact::class, 'outreach_contact_id');
    }

    public static function track(string $pageUrl, ?OutreachContact $contact = null): self
    {
        $backlink = static::firstOrNew(['page_hash' => self::hash($pageUrl)], ['page_url' => $pageUrl]);

        if ($contact) {
            $backlink->contact()->associate($contact);
        }
        $backlink->save();

        return $backlink;
    }

    public static function hash(string $url): string
    {
        return hash('sha256', $url);
    }
}
