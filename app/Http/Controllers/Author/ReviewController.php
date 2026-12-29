<?php

namespace App\Http\Controllers\Author;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Review;
use App\Notifications\ReviewReplied;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $mine = fn () => Review::published()->whereHas('product', fn ($q) => $q->where('author_id', Auth::id()));
        $query = $mine()->with('product', 'customer');
        if ($request->string('tab')->value() === 'needs_reply') {
            $query->whereNull('reply_body');
        }
        $reviews = $query->latest()->paginate(10)->withQueryString();

        return view('author.reviews', [
            'dashTitle' => 'Forge Market', 'dashSub' => 'Author workspace', 'navGroups' => Nav::author('reviews'),
            'reviews' => $reviews,
            'avgRating' => ($average = $mine()->whereNotNull('rating')->avg('rating')) ? number_format((float) $average, 1) : 'None yet',
            'unanswered' => $mine()->whereNull('reply_body')->count(),
        ]);
    }

    public function reply(Request $request, Review $review): RedirectResponse
    {
        $this->authorize('reply', $review);
        $data = $request->validate(['reply_body' => ['required', 'string', 'max:2000']]);
        $review->update(['reply_body' => $data['reply_body'], 'replied_at' => now()]);

        AuditLog::record('review.replied', $review);
        $review->customer?->notify(new ReviewReplied($review));

        return back()->with('status', 'Reply posted.');
    }
}
