<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A blog post or comparison page. It starts as a keyword idea, becomes a
 * draft, and only appears on the site once an admin approved it and its
 * publish time has passed.
 */
class Article extends Model
{
    public const TYPES = ['post' => 'Blog post', 'alternative' => 'Alternative to', 'versus' => 'Comparison (vs)'];

    protected $fillable = [
        'type', 'keyword', 'title', 'excerpt', 'body', 'faqs', 'product_id', 'competitor', 'comparison', 'checked_on',
    ];

    protected $attributes = ['type' => 'post', 'status' => 'idea'];

    protected function casts(): array
    {
        return [
            'checked_on' => 'date',
            'publish_at' => 'datetime',
            'approved_at' => 'datetime',
            'draft_requested_at' => 'datetime',
            'ai_drafted_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'approved')->where('publish_at', '<=', now());
    }

    public function scopePosts(Builder $query): Builder
    {
        return $query->where('type', 'post');
    }

    public function scopeComparisons(Builder $query): Builder
    {
        return $query->where('type', '!=', 'post');
    }

    /** Adds a keyword to the plan. Returns null when it is already there. */
    public static function plan(string $keyword, ?Product $product = null): ?self
    {
        $title = Str::ucfirst(Str::limit(Str::squish($keyword), 150, ''));
        $keyword = Str::lower($title);

        if ($keyword === '' || static::where('keyword', $keyword)->exists()) {
            return null;
        }

        $article = new static([
            'keyword' => $keyword,
            'title' => $title,
            'product_id' => $product?->id,
            'type' => match (true) {
                (bool) preg_match('/\bvs\.?\b|\bversus\b/i', $keyword) => 'versus',
                (bool) preg_match('/\balternatives?\b/i', $keyword) => 'alternative',
                default => 'post',
            },
        ]);
        $article->slug = static::freeSlug($keyword);
        $article->save();

        return $article;
    }

    public static function freeSlug(string $text, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($text) ?: 'article', 150, '');
        $slug = $base;

        for ($i = 2; static::where('slug', $slug)->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function isPublished(): bool
    {
        return $this->status === 'approved' && (bool) $this->publish_at?->isPast();
    }

    public function isScheduled(): bool
    {
        return $this->status === 'approved' && ! $this->isPublished();
    }

    public function isComparison(): bool
    {
        return $this->type !== 'post';
    }

    /** A scheduled article counts as changed on the day it went live. */
    public function lastChangedAt(): Carbon
    {
        return $this->updated_at->max($this->publish_at);
    }

    public function url(): string
    {
        return route($this->isComparison() ? 'compare.show' : 'blog.show', $this->slug);
    }

    /** HTML in the text is dropped, so a pasted or generated draft cannot add scripts. */
    public function bodyHtml(): string
    {
        return Str::markdown((string) $this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public function wordCount(): int
    {
        return str_word_count(strip_tags($this->bodyHtml()));
    }

    /**
     * Questions are written as "Q: ..." with the answer below it as "A: ...".
     *
     * @return list<array{question: string, answer: string}>
     */
    public function faqList(): array
    {
        preg_match_all('/^Q:[ \t]*(.+?)\R+A:[ \t]*(.+?)(?=\R+Q:|\s*\z)/msu', (string) $this->faqs, $matches, PREG_SET_ORDER);

        return array_map(fn (array $m) => ['question' => trim($m[1]), 'answer' => trim($m[2])], $matches);
    }

    /**
     * One row per line: "Feature | Ours | Theirs | https://source".
     *
     * @return list<array{feature: string, ours: string, theirs: string, source: ?string}>
     */
    public function comparisonRows(): array
    {
        $rows = [];

        foreach (preg_split('/\R/', (string) $this->comparison) as $line) {
            $cells = array_map('trim', explode('|', $line));

            if (count($cells) < 3 || in_array('', array_slice($cells, 0, 3), true)) {
                continue;
            }

            $source = $cells[3] ?? '';
            $rows[] = [
                'feature' => $cells[0], 'ours' => $cells[1], 'theirs' => $cells[2],
                'source' => preg_match('#^https?://\S+$#i', $source) ? $source : null,
            ];
        }

        return $rows;
    }
}
