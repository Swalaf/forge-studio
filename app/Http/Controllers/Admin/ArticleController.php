<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Visit;
use App\Services\Blog\ArticleChecker;
use App\Services\Blog\DraftWriter;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Keyword plan, drafts waiting for approval, and published articles.
 */
class ArticleController extends Controller
{
    public function index(DraftWriter $writer): View
    {
        $articles = Article::with('product')->latest('updated_at')->get();
        $live = $articles->where('status', 'approved')->sortByDesc('publish_at');

        return view('admin.articles', $this->page() + [
            'ideas' => $articles->where('status', 'idea')->sortBy('id'),
            'drafts' => $articles->where('status', 'draft'),
            'live' => $live,
            'results' => $this->results($live),
            'products' => Product::software()->live()->orderBy('title')->get(),
            'writerReady' => $writer->isConfigured(),
            'writerPaused' => $writer->isPaused(),
            'weekly' => $writer->weeklyLimit(),
            'autoPublish' => $writer->publishesByItself(),
        ]);
    }

    public function storeKeywords(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'keywords' => ['required', 'string', 'max:10000'],
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('listing_type', 'software')],
        ]);
        $product = Product::find($data['product_id'] ?? null);
        $added = collect(preg_split('/\R/', $data['keywords']))->map(fn (string $line) => Article::plan($line, $product))->filter()->count();

        return back()->with('status', $added ? "Added {$added} to the plan." : 'Nothing new to add. Those are already in the plan.');
    }

    /** Starting points taken from our own catalogue. They carry no search volume. */
    public function suggest(): RedirectResponse
    {
        $added = 0;

        foreach (Product::software()->live()->orderBy('title')->get() as $product) {
            $added += Article::plan("How to install and set up {$product->title}", $product) ? 1 : 0;
            $added += Article::plan("What it costs to run {$product->title} yourself", $product) ? 1 : 0;
        }
        foreach (Category::whereHas('products', fn ($query) => $query->software()->live())->orderBy('name')->get() as $category) {
            $added += Article::plan("How to choose a script: {$category->name}") ? 1 : 0;
        }

        return back()->with('status', $added ? "Added {$added} ideas." : 'No new ideas. Everything from your catalogue is already in the plan.');
    }

    public function updateWeeklyDrafts(Request $request): RedirectResponse
    {
        $data = $request->validate(['drafts_per_week' => ['required', 'integer', 'min:0', 'max:7']]);
        Setting::put(DraftWriter::WEEKLY_SETTING, (string) $data['drafts_per_week'], 'marketing');
        Setting::put(DraftWriter::AUTO_SETTING, $request->boolean('auto_publish') ? '1' : '0', 'marketing');
        AuditLog::record('blog.weekly_drafts', null, ['per_week' => $data['drafts_per_week']]);

        return back()->with('status', 'Saved.');
    }

    public function edit(Article $article, ArticleChecker $checker, DraftWriter $writer): View
    {
        return view('admin.article-edit', $this->page() + [
            'article' => $article,
            'problems' => $checker->problems($article),
            'products' => Product::software()->live()->orderBy('title')->get(),
            'writerReady' => $writer->isConfigured(),
        ]);
    }

    public function update(Request $request, Article $article, ArticleChecker $checker): RedirectResponse
    {
        $request->merge(['keyword' => mb_strtolower(trim((string) $request->input('keyword')))]);
        $data = $request->validate([
            'keyword' => ['required', 'string', 'max:150', Rule::unique('articles', 'keyword')->ignore($article)],
            'title' => ['required', 'string', 'max:150'],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'body' => ['nullable', 'string', 'max:100000'],
            'faqs' => ['nullable', 'string', 'max:10000'],
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('listing_type', 'software')],
            'competitor' => ['nullable', 'string', 'max:100'],
            'comparison' => ['nullable', 'string', 'max:10000'],
            'checked_on' => ['nullable', 'date', 'before_or_equal:today'],
            'type' => ['sometimes', Rule::in(array_keys(Article::TYPES))],
            'slug' => ['sometimes', 'required', 'alpha_dash:ascii', 'max:170', Rule::unique('articles', 'slug')->ignore($article)],
        ]);
        $article->fill($data);

        // The address is fixed after the first approval so shared links keep working.
        if ($article->approved_at) {
            $article->type = $article->getOriginal('type');
        } elseif (isset($data['slug'])) {
            $article->slug = mb_strtolower($data['slug']);
        }
        if ($article->status === 'idea' && filled($article->body)) {
            $article->status = 'draft';
            $article->draft_requested_at = null;
        }
        if ($article->status === 'approved' && $problems = $checker->problems($article)) {
            return back()->withInput()->withErrors(['body' => $problems]);
        }
        $article->save();

        return back()->with('status', $article->isPublished() ? 'Saved. The change is live.' : 'Saved.');
    }

    public function requestDraft(Article $article, DraftWriter $writer): RedirectResponse
    {
        abort_unless($writer->isConfigured() && $article->status === 'idea', 404);
        $article->forceFill(['draft_requested_at' => now(), 'draft_error' => null])->save();

        return back()->with('status', 'A draft is on its way. It appears under “Waiting for your approval” in a few minutes.');
    }

    public function approve(Request $request, Article $article, ArticleChecker $checker): RedirectResponse
    {
        abort_if($article->status === 'approved', 409);
        $data = $request->validate(['publish_at' => ['nullable', 'date', 'after:now']], ['publish_at.after' => 'Pick a time in the future, or leave it empty to publish now.']);

        if ($problems = $checker->problems($article)) {
            return back()->withErrors(['approve' => $problems]);
        }

        $publishAt = isset($data['publish_at']) ? Carbon::parse($data['publish_at']) : now();
        $article->forceFill([
            'status' => 'approved', 'publish_at' => $publishAt,
            'approved_at' => now(), 'approved_by' => $request->user()->id,
        ])->save();
        AuditLog::record('article.approved', $article, ['publish_at' => $publishAt->toIso8601String()]);

        return redirect()->route('admin.articles.index')->with('status', $article->isPublished() ? 'Published.' : 'Approved. It goes live on '.$publishAt->format('d M Y, H:i').' UTC.');
    }

    public function unpublish(Article $article): RedirectResponse
    {
        $article->forceFill(['status' => 'draft', 'publish_at' => null])->save();
        AuditLog::record('article.unpublished', $article);

        return back()->with('status', 'Taken off the site and moved back to drafts.');
    }

    public function destroy(Article $article): RedirectResponse
    {
        abort_if($article->status === 'approved', 409);
        AuditLog::record('article.deleted', $article, ['title' => $article->title]);
        $article->delete();

        return redirect()->route('admin.articles.index')->with('status', 'Deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function page(): array
    {
        return ['dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('blog')];
    }

    /**
     * Visits that started on each article, and what those visits went on to buy.
     *
     * @param  Collection<int, Article>  $articles
     * @return array<string, array{visits: int, orders: int, cents: int}>
     */
    private function results(Collection $articles): array
    {
        $paths = $articles->map(fn (Article $article) => $this->path($article))->values();
        $visits = Visit::whereIn('landing_path', $paths)->selectRaw('landing_path, count(*) as total')->groupBy('landing_path')->pluck('total', 'landing_path');
        $sales = Order::sales()->join('visits', 'visits.id', '=', 'orders.visit_id')->whereIn('visits.landing_path', $paths)
            ->selectRaw('visits.landing_path, count(*) as orders, sum(orders.total_cents) as cents')->groupBy('visits.landing_path')->toBase()->get()->keyBy('landing_path');

        return $articles->mapWithKeys(function (Article $article) use ($visits, $sales): array {
            $path = $this->path($article);

            return [$article->id => ['visits' => (int) ($visits[$path] ?? 0), 'orders' => (int) ($sales[$path]->orders ?? 0), 'cents' => (int) ($sales[$path]->cents ?? 0)]];
        })->all();
    }

    private function path(Article $article): string
    {
        return ($article->isComparison() ? '/compare/' : '/blog/').$article->slug;
    }
}
