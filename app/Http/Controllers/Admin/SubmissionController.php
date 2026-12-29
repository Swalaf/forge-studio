<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backlink;
use App\Models\Product;
use App\Models\Submission;
use App\Support\ListingPlaces;
use App\Support\Nav;
use App\Support\Seo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Ready text for listing forms, and a record of where we are listed. The
 * admin fills in and sends every form personally.
 */
class SubmissionController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::software()->live()->with('category')->orderBy('title')->get();
        $product = $products->firstWhere('id', $request->integer('product')) ?? $products->first();

        return view('admin.submissions', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('submissions'),
            'products' => $products,
            'product' => $product,
            'productKit' => $product ? $this->productKit($product) : [],
            'programmeKit' => $this->programmeKit($products),
            'submissions' => Submission::all()->keyBy('place'),
        ]);
    }

    public function update(Request $request, string $place): RedirectResponse
    {
        abort_unless(isset(ListingPlaces::ALL[$place]), 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Submission::STATUSES))],
            'listing_url' => ['nullable', 'url:http,https', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $submission = Submission::updateOrCreate(['place' => $place], $data);

        // The weekly check then tells us whether the listing links to us.
        if ($submission->status === 'listed' && $submission->listing_url) {
            Backlink::track($submission->listing_url);
        }

        return back()->with('status', ListingPlaces::ALL[$place]['name'].' saved.');
    }

    /**
     * @return array<string, string>
     */
    private function productKit(Product $product): array
    {
        return array_filter([
            'Name' => $product->title,
            'Website' => route('market.show', $product),
            'One line' => (string) $product->tagline,
            'Description' => Str::limit(trim(strip_tags((string) $product->description)), 1000),
            'Price' => Product::money($product->currentPriceCents()).' once for a regular licence',
            'Category' => (string) $product->category?->name,
            'Built with' => implode(', ', $product->tech_stack ?? []),
            'Demo' => (string) $product->demo_url,
        ]);
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return array<string, string>
     */
    private function programmeKit(Collection $products): array
    {
        $eligible = $products->where('affiliate_pct', '>', 0);

        if ($eligible->isEmpty()) {
            return [];
        }

        $low = $eligible->min('affiliate_pct');
        $high = $eligible->max('affiliate_pct');
        $best = $eligible->sortByDesc(fn (Product $product) => $product->currentPriceCents() * $product->affiliate_pct)->first();

        return [
            'Programme' => Seo::siteName().' partner programme',
            'Sign-up page' => route('partners'),
            'Commission' => ($low === $high ? "{$high}%" : "{$low}% to {$high}%").' of each sale, paid once per sale',
            'Best earner' => $best->title.', '.Product::money(intdiv($best->currentPriceCents() * $best->affiliate_pct, 100)).' per regular licence today',
            'Cookie' => config('affiliates.cookie_days').' days',
            'Payout' => 'Paid by hand after a '.config('affiliates.hold_days').'-day refund window',
            'Tracking' => 'Our own system',
            'Description' => Seo::siteName().' sells self-hosted PHP and Laravel scripts with licence keys, updates and support. Partners share a link and earn a share of each sale it brings.',
        ];
    }
}
