<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\Review;
use App\Models\ReviewRequest;
use App\Notifications\ReviewReplied;
use App\Services\Reviews\MarketplaceStats;
use App\Services\Reviews\ReviewStats;
use App\Support\Nav;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerReviewController extends Controller
{
    public const TABS = ['all' => 'All', 'pending' => 'Waiting', 'published' => 'Published', 'reported' => 'Reported', 'unanswered' => 'No reply yet', 'imported' => 'Historical testimonials', 'rejected' => 'Rejected'];

    public function index(Request $request): View
    {
        return view('admin.reviews.index', $this->page($request->query('tab') === 'imported' ? 'historical' : 'reviews') + [
            'reviews' => $this->filtered($request)->with('product', 'customer', 'media')->latest('id')->paginate(20)->withQueryString(),
            'tab' => $this->tab($request),
            'counts' => ['pending' => Review::where('status', 'pending')->count(), 'reported' => $this->tabbed('reported')->count()],
            'products' => Product::software()->orderBy('title')->pluck('title', 'id'),
            'stats' => [
                ['k' => 'Waiting for you', 'v' => number_format(Review::where('status', 'pending')->count()), 'tone' => 'wait'],
                ['k' => 'Published', 'v' => number_format(Review::published()->count()), 'tone' => 'ok'],
                ['k' => 'Average rating', 'v' => MarketplaceStats::all()['average'] ? number_format(MarketplaceStats::all()['average'], 1) : 'None yet'],
                ['k' => 'Verified purchases', 'v' => number_format(Review::published()->where('is_verified', true)->count())],
            ],
        ]);
    }

    public function show(Review $review): View
    {
        return view('admin.reviews.show', $this->page($review->isImported() ? 'historical' : 'reviews') + [
            'review' => $review->load('product', 'customer', 'media', 'moderator', 'license.orderItem', 'importRow.import', 'reports'),
            'history' => AuditLog::where('subject_type', $review->getMorphClass())->where('subject_id', $review->id)->with('actor')->latest('id')->limit(50)->get(),
        ]);
    }

    public function publish(Review $review): RedirectResponse
    {
        $this->decide($review, 'published');

        return back()->with('status', 'Review published.');
    }

    public function reject(Request $request, Review $review): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(Review::REJECT_REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['reason.required' => 'Pick the rule this review breaks. A low rating is not a reason.']);
        $this->decide($review, 'rejected', $data['reason'], $data['note'] ?? null);

        return back()->with('status', 'Review rejected. Its text is kept here and in the history.');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reviews' => ['required', 'array', 'max:100'],
            'reviews.*' => ['integer'],
            'action' => ['required', Rule::in(['publish', 'reject'])],
            'reason' => ['nullable', 'required_if:action,reject', Rule::in(array_keys(Review::REJECT_REASONS))],
        ], ['reviews.required' => 'Tick at least one review.', 'reason.required_if' => 'Pick the rule these reviews break.']);

        $reviews = Review::findMany($data['reviews']);
        $reviews->each(fn (Review $review) => $this->decide($review, $data['action'] === 'publish' ? 'published' : 'rejected', $data['reason'] ?? null));

        return back()->with('status', $reviews->count().' '.str('review')->plural($reviews->count()).' '.($data['action'] === 'publish' ? 'published.' : 'rejected.'));
    }

    public function reply(Request $request, Review $review): RedirectResponse
    {
        $data = $request->validate(['reply_body' => ['nullable', 'string', 'max:2000']]);
        $reply = trim($data['reply_body'] ?? '') ?: null;
        $isNew = $reply && ! $review->reply_body;
        $before = $review->reply_body;
        $review->update(['reply_body' => $reply, 'replied_at' => $reply ? ($review->replied_at ?? now()) : null]);
        AuditLog::record($reply ? 'review.replied' : 'review.reply_removed', $review, ['before' => $before]);

        if ($isNew && $review->status === 'published') {
            rescue(fn () => $review->customer?->notify(new ReviewReplied($review)));
        }

        return back()->with('status', $reply ? 'Reply saved.' : 'Reply removed.');
    }

    public function feature(Review $review): RedirectResponse
    {
        abort_unless($review->status === 'published', 422, 'Publish the review first.');
        $review->update(['is_featured' => ! $review->is_featured]);
        AuditLog::record($review->is_featured ? 'review.featured' : 'review.unfeatured', $review);

        return back()->with('status', $review->is_featured ? 'This review now comes first on the homepage.' : 'No longer featured.');
    }

    /** Imported text can be corrected here. What a customer wrote on this site cannot. */
    public function update(Request $request, Review $review): RedirectResponse
    {
        abort_unless($review->isImported(), 403, 'Only the customer can change a review written on this site.');
        $data = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')->where('listing_type', 'software')],
            'display_name' => ['required', 'string', 'max:60'],
            'country' => ['nullable', 'string', 'max:60'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:3000'],
        ]);

        $before = Arr::only($review->getAttributes(), array_keys($data));
        $review->update($data + ['original_body' => $review->original_body ?? $review->body]);
        AuditLog::record('review.imported_text_edited', $review, ['before' => $before]);

        return back()->with('status', 'Saved. The original is still kept.');
    }

    public function resolveReports(Review $review): RedirectResponse
    {
        $review->reports()->whereNull('resolved_at')->update(['resolved_at' => now()]);
        $review->forceFill(['open_reports_count' => 0])->save();
        AuditLog::record('review.reports_dismissed', $review);

        return back()->with('status', 'Reports closed. The review stays as it is.');
    }

    public function analytics(): View
    {
        $products = Product::software()->live()->orderBy('title')->get();

        return view('admin.reviews.analytics', $this->page('review-analytics') + [
            'rows' => $products->map(fn (Product $product) => [
                'product' => $product,
                'summary' => ReviewStats::for($product->id),
            ])->sortByDesc(fn (array $row) => $row['summary']['reviews'])->values(),
            'pending' => Review::where('status', 'pending')->selectRaw('product_id, count(*) as total')->groupBy('product_id')->pluck('total', 'product_id'),
            'replied' => Review::published()->whereNotNull('reply_body')->selectRaw('product_id, count(*) as total')->groupBy('product_id')->pluck('total', 'product_id'),
            'months' => collect(range(5, 0))->map(fn (int $back) => now()->startOfMonth()->subMonths($back))->map(fn ($month) => [
                'label' => $month->format('M Y'),
                'count' => Review::whereIn('source', Review::WRITTEN_HERE)->whereBetween('created_at', [$month, $month->copy()->endOfMonth()])->count(),
            ]),
            'sources' => Review::published()->selectRaw('source, count(*) as total')->groupBy('source')->orderByDesc('total')->pluck('total', 'source'),
            'asked' => ReviewRequest::where('sent_count', '>', 0)->count(),
            'answered' => ReviewRequest::where('sent_count', '>', 0)->where('status', 'reviewed')->count(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        AuditLog::record('reviews.exported', null, ['tab' => $this->tab($request)]);

        return response()->streamDownload(function () use ($request): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Script', 'Name', 'Country', 'Rating', ...array_values(Review::CATEGORIES), 'Title', 'Review', 'Source', 'Verified purchase', 'Status', 'Date', 'Version', 'Helpful votes', 'Reply'], escape: '');
            foreach ($this->filtered($request)->with('product', 'customer')->lazyById() as $review) {
                fputcsv($out, array_map($this->safeCell(...), [
                    $review->id, $review->product->title, $review->authorName(), $review->country, $review->rating,
                    ...array_map(fn (string $key) => $review->getAttribute('rating_'.$key), array_keys(Review::CATEGORIES)),
                    $review->title, $review->body, $review->sourceLabel(), $review->is_verified ? 'Yes' : 'No', $review->status,
                    $review->shownDate()?->toDateString(), $review->product_version, $review->helpful_count, $review->reply_body,
                ]), escape: '');
            }
            fclose($out);
        }, 'reviews-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    private function decide(Review $review, string $status, ?string $reason = null, ?string $note = null): void
    {
        $before = $review->status;
        $review->update([
            'status' => $status, 'moderation_reason' => $reason, 'moderation_note' => $note, 'moderated_by' => auth()->id(), 'moderated_at' => now(),
            'flag_reason' => $status === 'published' ? null : $review->flag_reason, 'is_featured' => $status === 'published' && $review->is_featured,
        ]);
        AuditLog::record('review.'.$status, $review, array_filter(['before' => $before, 'rating' => $review->rating, 'reason' => $reason, 'note' => $note]));
    }

    private function tab(Request $request): string
    {
        return array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'all';
    }

    private function tabbed(string $tab): Builder
    {
        return match ($tab) {
            'pending', 'published', 'rejected' => Review::where('status', $tab),
            'reported' => Review::where('open_reports_count', '>', 0),
            'unanswered' => Review::published()->whereNull('reply_body'),
            'imported' => Review::whereNotIn('source', Review::WRITTEN_HERE),
            default => Review::query(),
        };
    }

    private function filtered(Request $request): Builder
    {
        $search = $request->string('q')->trim()->value();

        return $this->tabbed($this->tab($request))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('body', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%")->orWhere('display_name', 'like', "%{$search}%")))
            ->when($request->integer('product'), fn (Builder $query, int $id) => $query->where('product_id', $id))
            ->when($request->integer('stars'), fn (Builder $query, int $stars) => $query->where('rating', $stars));
    }

    /** Customers choose these values, so stop spreadsheets from running them as formulas. */
    private function safeCell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** @return array<string, mixed> */
    private function page(string $active): array
    {
        return ['dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin($active)];
    }
}
