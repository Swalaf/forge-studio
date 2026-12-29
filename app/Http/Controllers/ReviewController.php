<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Product;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\ReviewRequest;
use App\Models\User;
use App\Services\Reviews\ReviewSubmitter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class ReviewController extends Controller
{
    public const SORTS = ['recent' => 'Most recent', 'helpful' => 'Most helpful', 'highest' => 'Highest rating', 'lowest' => 'Lowest rating'];

    private const PER_PAGE = 6;

    public function __construct(private ReviewSubmitter $submitter) {}

    /** The list on its own, for filtering and "load more" without reloading the page. */
    public function index(Request $request, Product $product): View|RedirectResponse
    {
        abort_unless($product->isLive() && ! $product->isAcquisition(), 404);

        if (! $request->ajax()) {
            return redirect()->to(route('market.show', ['product' => $product] + $request->query()).'#reviews');
        }

        return view('market.partials.review-list', ['product' => $product, 'reviews' => self::listFor($product, $request)]);
    }

    /** @return LengthAwarePaginator<int, Review> */
    public static function listFor(Product $product, Request $request): LengthAwarePaginator
    {
        $sort = array_key_exists((string) $request->query('sort'), self::SORTS) ? (string) $request->query('sort') : 'recent';
        $category = array_key_exists((string) $request->query('category'), Review::CATEGORIES) ? (string) $request->query('category') : null;
        $star = $request->integer('stars');

        return Review::published()->where('product_id', $product->id)->with('customer', 'media')
            ->when($request->boolean('verified'), fn (Builder $query) => $query->where('is_verified', true))
            ->when($request->boolean('photos'), fn (Builder $query) => $query->has('media'))
            ->when($star >= 1 && $star <= 5, fn (Builder $query) => $query->where('rating', $star))
            ->when($category, fn (Builder $query) => $query->whereNotNull('rating_'.$category))
            ->tap(fn (Builder $query) => match ($sort) {
                'helpful' => $query->orderByDesc('helpful_count'),
                // Testimonials without a rating go last in both directions.
                'highest' => $query->orderByRaw('rating is null')->orderByDesc($category ? 'rating_'.$category : 'rating'),
                'lowest' => $query->orderByRaw('rating is null')->orderBy($category ? 'rating_'.$category : 'rating'),
                default => $query,
            })
            ->orderByRaw('coalesce(reviewed_on, published_at) desc')->orderByDesc('id')
            ->paginate(self::PER_PAGE, pageName: 'reviews')
            ->withPath(route('reviews.index', $product))->appends($request->only('sort', 'verified', 'photos', 'stars', 'category'));
    }

    public function store(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        abort_unless($product->isLive() && ! $product->isAcquisition(), 404);

        $licence = ReviewSubmitter::licenceFor($request->user(), $product);
        abort_unless($licence !== null, 403, 'Only buyers of this script can review it.');

        return $this->save($request, $product, $request->user(), $licence);
    }

    /** Opened from the personal link in a review request. */
    public function invite(Request $request, ReviewRequest $reviewRequest): View
    {
        $reviewRequest->load('product.banner', 'review.media');
        abort_unless($reviewRequest->product->isLive(), 404);

        return view('market.review-invite', [
            'invite' => $reviewRequest,
            'product' => $reviewRequest->product,
            'review' => $this->reviewOf($reviewRequest),
            'stars' => $request->integer('stars'),
            'unsubscribed' => ! $reviewRequest->email || Lead::where('email', Lead::normalizeEmail($reviewRequest->email))->whereNotNull('unsubscribed_at')->exists(),
        ]);
    }

    public function storeInvite(Request $request, ReviewRequest $reviewRequest): JsonResponse|RedirectResponse
    {
        abort_unless($reviewRequest->product->isLive(), 404);

        return $this->save($request, $reviewRequest->product, $reviewRequest->customer, $reviewRequest->license, $reviewRequest);
    }

    public function helpful(Request $request, Review $review): JsonResponse
    {
        abort_unless($review->status === 'published', 404);
        abort_if($request->user() && $request->user()->id === $review->customer_id, 403, 'You cannot vote on your own review.');

        $voter = $this->visitorKey($request);
        // Pressing again takes the vote back.
        if (! $review->votes()->where('voter', $voter)->delete()) {
            try {
                $review->votes()->create(['voter' => $voter]);
            } catch (UniqueConstraintViolationException) {
                // The same person pressed twice at once; one vote is stored.
            }
        }

        $count = $review->votes()->count();
        Review::whereKey($review->id)->toBase()->update(['helpful_count' => $count]);

        return response()->json(['count' => $count, 'voted' => $review->votes()->where('voter', $voter)->exists()]);
    }

    public function report(Request $request, Review $review): JsonResponse
    {
        abort_unless($review->status === 'published', 404);
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(ReviewReport::REASONS))],
            'details' => ['nullable', 'string', 'max:500'],
        ]);

        $review->reports()->firstOrCreate(['reporter' => $this->visitorKey($request)], $data);
        Review::whereKey($review->id)->toBase()->update(['open_reports_count' => $review->reports()->whereNull('resolved_at')->count()]);

        return response()->json(['message' => 'Thank you. We will look at this review.']);
    }

    private function save(Request $request, Product $product, ?User $customer, mixed $licence, ?ReviewRequest $invite = null): JsonResponse|RedirectResponse
    {
        $data = $request->validate(ReviewSubmitter::rules(), ReviewSubmitter::messages());

        // People never see the "website" box; only form-filling bots complete it.
        if (filled($request->input('website'))) {
            $message = 'Thank you for your review.';
        } else {
            try {
                $review = $this->submitter->save($request, $product, $data, $customer, $licence, $invite);
            } catch (UniqueConstraintViolationException) {
                return $this->answer($request, 'Your review was already sent.');
            } catch (RuntimeException $exception) {
                report($exception);

                return $request->expectsJson()
                    ? response()->json(['message' => 'One of the pictures could not be used. Try another one.', 'errors' => ['screenshots' => ['One of the pictures could not be used. Try another one.']]], 422)
                    : back()->withInput()->withErrors(['screenshots' => 'One of the pictures could not be used. Try another one.']);
            }
            $message = $review->status === 'published' ? 'Thank you. Your review is live.' : 'Thank you. Your review will appear once we have checked it. We publish good and bad reviews alike.';
        }

        return $this->answer($request, $message);
    }

    private function answer(Request $request, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('status', $message);
    }

    private function reviewOf(ReviewRequest $invite): ?Review
    {
        return $invite->review ?? ($invite->customer_id
            ? Review::with('media')->where('product_id', $invite->product_id)->where('customer_id', $invite->customer_id)->first() : null);
    }

    /** One vote or report per account, or per network address for visitors. The address itself is not stored. */
    private function visitorKey(Request $request): string
    {
        return hash_hmac('sha256', $request->user() ? 'user-'.$request->user()->id : 'ip-'.$request->ip(), (string) config('app.key'));
    }
}
