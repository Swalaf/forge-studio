<?php

namespace App\Services\Blog;

use App\Models\Article;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Seo;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Writes first drafts with Google's Gemini API, whose free tier is enough for
 * a few articles a week. Off until GEMINI_API_KEY is set. Google may use free
 * requests to improve its products, so only public script details are sent.
 * Drafts wait for an admin unless the owner switches on publishing by itself.
 */
class DraftWriter
{
    public const WEEKLY_SETTING = 'blog_drafts_per_week';

    public const AUTO_SETTING = 'blog_auto_publish';

    /** No automatic drafts while this many are still waiting for a review. */
    public const MAX_WAITING = 5;

    private const PAUSE_KEY = 'blog.writer-paused';

    private const PAUSE_HOURS = 6;

    public function isPaused(): bool
    {
        return Cache::has(self::PAUSE_KEY);
    }

    public function isConfigured(): bool
    {
        return filled(config('services.gemini.key'));
    }

    public function weeklyLimit(): int
    {
        return (int) Setting::get(self::WEEKLY_SETTING, 0);
    }

    public function publishesByItself(): bool
    {
        return Setting::get(self::AUTO_SETTING) === '1';
    }

    /** Adds the configured questions once nothing is left to write. */
    public function planKeywords(): void
    {
        if ($this->weeklyLimit() === 0 || Article::posts()->where('status', 'idea')->whereNull('draft_error')->exists()) {
            return;
        }

        $lists = config('blog.keywords');

        for ($round = 0; $round < max(array_map('count', $lists)); $round++) {
            foreach ($lists as $name => $keywords) {
                $product = isset($keywords[$round]) ? Product::software()->live()->named($name)->first() : null;

                if ($product) {
                    Article::plan($keywords[$round], $product);
                }
            }
        }
    }

    /** The next article to write: one an admin asked for, or an idea within the weekly number. */
    public function next(): ?Article
    {
        if (Cache::has(self::PAUSE_KEY)) {
            return null;
        }
        if ($requested = Article::where('status', 'idea')->whereNotNull('draft_requested_at')->oldest('draft_requested_at')->first()) {
            return $requested;
        }

        if (Article::where('ai_drafted_at', '>=', now()->subWeek())->count() >= $this->weeklyLimit()
            || Article::where('status', 'draft')->count() >= self::MAX_WAITING) {
            return null;
        }

        // Publishing by itself spreads the week's articles out instead of posting them all at once.
        $limit = $this->weeklyLimit();
        if ($this->publishesByItself() && $limit > 0 && Article::where('ai_drafted_at', '>', now()->subHours(intdiv(168, $limit)))->exists()) {
            return null;
        }

        // Comparisons need facts about another company's product, so a person starts those.
        return Article::posts()->where('status', 'idea')->whereNull('draft_error')->oldest('id')->first();
    }

    public function write(Article $article): void
    {
        try {
            $draft = $this->ask($article);
        } catch (WriterPausedException $exception) {
            $article->forceFill(['draft_requested_at' => $article->draft_requested_at ?? now()])->save();

            throw $exception;
        } catch (RuntimeException $exception) {
            $article->forceFill(['draft_requested_at' => null, 'draft_error' => Str::limit($exception->getMessage(), 290)])->save();

            throw $exception;
        }

        $article->fill([
            'title' => Str::limit($draft['title'], 150, ''),
            'excerpt' => Str::limit($draft['summary'], 300, ''),
            'body' => $draft['body_markdown'],
            'faqs' => collect($draft['faqs'])->map(fn (array $faq) => 'Q: '.Str::squish($faq['question'])."\nA: ".Str::squish($faq['answer']))->implode("\n\n"),
        ]);
        $article->forceFill(['status' => 'draft', 'draft_requested_at' => null, 'draft_error' => null, 'ai_drafted_at' => now()])->save();
    }

    /**
     * @return array{title: string, summary: string, body_markdown: string, faqs: list<array{question: string, answer: string}>}
     */
    private function ask(Article $article): array
    {
        try {
            $response = Http::withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                ->acceptJson()->timeout(300)
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.config('services.gemini.model').':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $this->instructions()]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $this->brief($article)]]]],
                    'generationConfig' => ['responseMimeType' => 'application/json', 'responseJsonSchema' => $this->schema(), 'maxOutputTokens' => 16000],
                ]);
        } catch (ConnectionException) {
            throw $this->paused('The writing service did not answer in time.');
        }

        if ($response->tooManyRequests()) {
            throw $this->paused('The free limit is used up for now.');
        }
        if ($response->serverError()) {
            throw $this->paused('The writing service is not available right now.');
        }
        if ($response->failed()) {
            throw new RuntimeException('The writing service refused the request: '.($response->json('error.message') ?: 'error '.$response->status()));
        }

        $reason = $response->json('promptFeedback.blockReason') ?? $response->json('candidates.0.finishReason');
        if ($reason !== 'STOP') {
            throw new RuntimeException('The writing service stopped before finishing ('.($reason ?? 'no reason given').'). Nothing was saved.');
        }

        // Parts marked "thought" are the model's notes, not the answer.
        $text = collect($response->json('candidates.0.content.parts'))->reject(fn (array $part) => $part['thought'] ?? false)->pluck('text')->implode('');
        $draft = json_decode($text, true);

        if (! is_array($draft) || blank($draft['title'] ?? null) || blank($draft['body_markdown'] ?? null) || ! is_string($draft['summary'] ?? null) || ! is_array($draft['faqs'] ?? null)) {
            throw new RuntimeException('The writing service sent back an unusable draft. Nothing was saved.');
        }

        return $draft;
    }

    /** A temporary problem: wait, then try the same article again. */
    private function paused(string $message): WriterPausedException
    {
        Cache::put(self::PAUSE_KEY, true, now()->addHours(self::PAUSE_HOURS));

        return new WriterPausedException($message.' It will try again in about '.self::PAUSE_HOURS.' hours.');
    }

    private function instructions(): string
    {
        $site = Seo::siteName();

        return <<<TEXT
        You write articles for the blog of {$site}, a shop that sells self-hosted PHP and Laravel scripts. Readers are business owners and developers deciding what to use or trying to get something working.

        Answer the reader's question in the first paragraph, then go into useful detail: steps, examples, costs to plan for, mistakes to avoid. Use plain, short sentences and descriptive headings. Aim for 900 to 1,400 words.

        Only state facts about our scripts that are in the brief. Never invent features, prices, customers, results, statistics, quotes or reviews. If you state a specific fact from general knowledge that could be wrong or out of date, such as a price, limit, version or law, put [CHECK: what to confirm] right after it. An article with a mark is held back until an editor checks it, so leave out anything you are unsure of when the article works without it.

        When the brief names our script, finish with a short section recommending it as a way to solve the reader's problem, with a link to its page. Say plainly who it does not suit.

        body_markdown is Markdown without a top-level title and without the questions, which go in faqs. summary is at most 155 characters. Write 3 to 5 faqs that add something the article does not already say.
        TEXT;
    }

    private function brief(Article $article): string
    {
        $lines = ['Write the article for this search: '.$article->keyword, 'Kind of page: '.Article::TYPES[$article->type]];

        if ($article->competitor) {
            $lines[] = 'Compare with: '.$article->competitor;
        }
        if ($article->comparison) {
            $lines[] = "Checked facts, one per line as feature | ours | theirs | source:\n".$article->comparison;
        }
        if ($product = $article->product) {
            $lines[] = "Our script:\n".implode("\n", array_filter([
                'Name: '.$product->title,
                'Page: '.route('market.show', $product),
                'Price today: '.Product::money($product->currentPriceCents()),
                $product->tagline ? 'Tagline: '.$product->tagline : null,
                $product->tech_stack ? 'Built with: '.implode(', ', $product->tech_stack) : null,
                'Description: '.Str::limit(strip_tags((string) $product->description), 6000),
            ]));
        }

        if ($video = $article->video) {
            $lines[] = "This article goes with our own YouTube video, shown at the top of the page. Turn what it teaches into a complete written guide, not a transcript.\n".implode("\n", array_filter([
                'Video title: '.$video->title,
                $video->description ? 'Video description: '.Str::limit($video->description, 4000) : null,
                $video->transcript ? 'Transcript: '.Str::limit($video->transcript, 60000) : null,
            ]));
        }

        $existing = Article::published()->latest('publish_at')->limit(20)->get()->map(fn (Article $other) => "- {$other->title}: {$other->url()}")->implode("\n");
        if ($existing !== '') {
            $lines[] = "Articles we already have. Link to one where it helps, and do not repeat them:\n".$existing;
        }

        return implode("\n\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(): array
    {
        $text = ['type' => 'string'];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['title', 'summary', 'body_markdown', 'faqs'],
            'properties' => [
                'title' => $text, 'summary' => $text, 'body_markdown' => $text,
                'faqs' => ['type' => 'array', 'items' => [
                    'type' => 'object', 'additionalProperties' => false, 'required' => ['question', 'answer'],
                    'properties' => ['question' => $text, 'answer' => $text],
                ]],
            ],
        ];
    }
}
