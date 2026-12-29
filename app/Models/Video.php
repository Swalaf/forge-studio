<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One of our YouTube videos. Its short link (/v/12) sends viewers to the
 * script it is about and marks the visit, so sales can be counted per video.
 */
class Video extends Model
{
    protected $fillable = [
        'video_channel_id', 'youtube_id', 'title', 'description', 'transcript', 'views',
        'product_id', 'coupon_id', 'show_on_product', 'published_at',
    ];

    protected function casts(): array
    {
        return ['show_on_product' => 'boolean', 'published_at' => 'datetime', 'views' => 'integer'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(VideoChannel::class, 'video_channel_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function article(): HasOne
    {
        return $this->hasOne(Article::class);
    }

    /** Reads the video ID from a watch, share, Shorts, live or embed address. */
    public static function idFrom(string $value): ?string
    {
        $value = trim($value);

        return preg_match('/^[A-Za-z0-9_-]{11}$/', $value)
            || preg_match('#(?:youtu\.be/|youtube\.com/(?:shorts/|embed/|live/|watch\?(?:[^\s\#]*&)?v=))([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])#', $value, $m)
            ? ($m[1] ?? $value) : null;
    }

    /** How this video is named in visit and order statistics. */
    public function tag(): string
    {
        return 'video-'.$this->id;
    }

    public function shortUrl(): string
    {
        return route('videos.go', $this);
    }

    public function targetUrl(): string
    {
        $tags = ['utm_source' => 'youtube', 'utm_medium' => 'video', 'utm_content' => $this->tag()];

        if (! $this->product?->isLive() || $this->product->isAcquisition()) {
            return route('market.browse', $tags);
        }
        if ($this->couponRuns()) {
            $tags['coupon'] = $this->coupon->code;
        }

        return route('market.show', ['product' => $this->product] + $tags);
    }

    /** A code is only mentioned while it really works for this script. */
    public function couponRuns(): bool
    {
        $coupon = $this->coupon;

        return $coupon && $coupon->is_active && ! $coupon->ends_at?->isPast() && $coupon->usesLeft() !== 0
            && (! $coupon->product_id || $coupon->product_id === $this->product_id);
    }

    /** Lines to paste at the top of the YouTube description. */
    public function descriptionBlock(): string
    {
        $lines = [($this->product ? "Get {$this->product->title}" : 'See our scripts').': '.$this->shortUrl()];

        if ($this->couponRuns()) {
            $lines[] = "Use code {$this->coupon->code} for {$this->coupon->label()}".($this->coupon->ends_at ? ' until '.$this->coupon->ends_at->format('d M Y') : '').'.';
        }
        if ($this->product?->demo_url) {
            $lines[] = 'Try the live demo: '.$this->product->demo_url;
        }
        if ($this->article?->isPublished()) {
            $lines[] = 'Written guide: '.$this->article->url();
        }

        return implode("\n", $lines);
    }

    public function watchUrl(): string
    {
        return 'https://www.youtube.com/watch?v='.$this->youtube_id;
    }

    public function thumbnailUrl(): string
    {
        return 'https://i.ytimg.com/vi/'.$this->youtube_id.'/hqdefault.jpg';
    }
}
