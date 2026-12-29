<?php

namespace App\Services\Blog;

use App\Models\Article;
use App\Models\Product;

/**
 * Stops thin, copied or unfinished articles from being approved.
 */
class ArticleChecker
{
    public const MIN_WORDS = 600;

    public const MIN_WORDS_COMPARISON = 300;

    /** Competitor facts older than this must be checked again. */
    public const FACTS_VALID_DAYS = 180;

    private const MAX_OVERLAP = 0.2;

    /**
     * @return list<string> What must be fixed first, in plain words. Empty when it can be approved.
     */
    public function problems(Article $article): array
    {
        $problems = [];
        $minimum = $article->isComparison() ? self::MIN_WORDS_COMPARISON : self::MIN_WORDS;
        $words = $article->wordCount();

        if ($words < $minimum) {
            $problems[] = "The article has {$words} words. It needs at least {$minimum}.";
        }
        if (! $article->excerpt) {
            $problems[] = 'Add a short summary. Search engines show it under the title.';
        }
        if (preg_match('/\[CHECK|\bTODO\b|lorem ipsum/i', implode(' ', [$article->title, $article->excerpt, $article->body, $article->faqs, $article->comparison]))) {
            $problems[] = 'Some facts are still marked [CHECK]. Confirm or remove each one, then delete the mark.';
        }
        if ($copy = $this->copiedFrom($article)) {
            $problems[] = "Too much of the text is the same as “{$copy}”. Rewrite it so it adds something new.";
        }

        return $article->isComparison() ? [...$problems, ...$this->comparisonProblems($article)] : $problems;
    }

    /**
     * @return list<string>
     */
    private function comparisonProblems(Article $article): array
    {
        $problems = [];
        $rows = $article->comparisonRows();

        if (! $article->competitor) {
            $problems[] = 'Name the product you are comparing with.';
        }
        if (! $article->product?->isLive()) {
            $problems[] = 'Choose one of your live scripts to compare.';
        }
        if (count($rows) < 4) {
            $problems[] = 'Add at least four comparison rows.';
        }
        if (collect($rows)->contains(fn (array $row) => $row['source'] === null)) {
            $problems[] = 'Every comparison row needs a link that proves what you say about the other product.';
        }
        if (! $article->checked_on || $article->checked_on->lt(today()->subDays(self::FACTS_VALID_DAYS))) {
            $problems[] = 'Enter the date you checked the facts about the other product. It must be within the last '.self::FACTS_VALID_DAYS.' days.';
        }

        return $problems;
    }

    private function copiedFrom(Article $article): ?string
    {
        $phrases = $this->phrases($article->body);

        if ($phrases === []) {
            return null;
        }

        foreach (Article::whereKeyNot($article->id)->whereNotNull('body')->select('id', 'title', 'body')->lazyById() as $other) {
            if ($this->overlap($phrases, $other->body) > self::MAX_OVERLAP) {
                return $other->title;
            }
        }
        foreach (Product::whereNotNull('description')->select('id', 'title', 'description')->lazyById() as $product) {
            if ($this->overlap($phrases, $product->description) > self::MAX_OVERLAP) {
                return $product->title;
            }
        }

        return null;
    }

    /**
     * @param  array<string, true>  $phrases
     */
    private function overlap(array $phrases, ?string $other): float
    {
        return count(array_intersect_key($phrases, $this->phrases($other))) / count($phrases);
    }

    /**
     * Every run of six words, used to spot copied sentences.
     *
     * @return array<string, true>
     */
    private function phrases(?string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(strip_tags((string) $text)), -1, PREG_SPLIT_NO_EMPTY);
        $phrases = [];

        for ($i = 0; $i + 6 <= count($words); $i++) {
            $phrases[implode(' ', array_slice($words, $i, 6))] = true;
        }

        return $phrases;
    }
}
