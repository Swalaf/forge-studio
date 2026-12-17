<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Support\Nav;
use App\Support\SaleInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Set (or clear) countdown pricing for many products at once: one start time,
 * the hours each stage runs, and anchor/sale discounts as a % of each
 * product's own regular price.
 */
class PricingCountdownController extends Controller
{
    public function edit(): View
    {
        $products = Product::software()->live()->with('category')->orderBy('title')->get();

        return view('admin.pricing-countdown', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('pricing'),
            'products' => $products,
            'categories' => Category::whereIn('id', $products->pluck('category_id')->filter()->unique())->orderBy('name')->get(),
        ]);
    }

    public function apply(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'in:all,category'],
            'category_id' => ['nullable', 'required_if:scope,category', 'exists:categories,id'],
            'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'timezone' => ['nullable', 'timezone'],
            'anchor_pct' => ['nullable', 'integer', 'min:1', 'max:95', 'required_with:anchor_hours'],
            'anchor_hours' => ['nullable', 'integer', 'min:1', 'max:8760', 'required_with:anchor_pct'],
            'sale_pct' => ['nullable', 'integer', 'min:1', 'max:95', 'required_with:sale_hours'],
            'sale_hours' => ['nullable', 'integer', 'min:1', 'max:8760', 'required_with:sale_pct'],
        ], [
            'anchor_pct.required_with' => 'Give the anchor discount % as well as its hours.',
            'anchor_hours.required_with' => 'Give how many hours the anchor price runs.',
            'sale_pct.required_with' => 'Give the sale discount % as well as its hours.',
            'sale_hours.required_with' => 'Give how many hours the sale price runs.',
        ]);

        $hasAnchor = ! empty($data['anchor_pct']);
        $hasSale = ! empty($data['sale_pct']);
        if (! $hasAnchor && ! $hasSale) {
            return back()->withInput()->withErrors(['anchor_pct' => 'Set the anchor stage, the sale stage, or both.']);
        }
        if ($hasAnchor && $hasSale && (int) $data['anchor_pct'] <= (int) $data['sale_pct']) {
            return back()->withInput()->withErrors(['anchor_pct' => 'The anchor discount must be bigger than the sale discount (the anchor price is the cheapest stage).']);
        }

        $start = ! empty($data['starts_at'])
            ? CarbonImmutable::parse(SaleInput::toUtc($data['starts_at'], $data['timezone'] ?? config('app.timezone', 'UTC')))
            : CarbonImmutable::now()->startOfMinute();
        $anchorEnds = $hasAnchor ? $start->addHours((int) $data['anchor_hours']) : null;
        $saleEnds = $hasSale ? ($anchorEnds ?? $start)->addHours((int) $data['sale_hours']) : null;
        if (($saleEnds ?? $anchorEnds)->isPast()) {
            return back()->withInput()->withErrors(['starts_at' => 'With that start time the countdown would already be over. Pick a later start.']);
        }

        $count = 0;
        DB::transaction(function () use ($data, $start, $anchorEnds, $saleEnds, $hasAnchor, $hasSale, &$count) {
            foreach ($this->scope($data)->where('price_cents', '>', 0)->lockForUpdate()->get() as $product) {
                $price = (int) $product->price_cents;
                $anchor = $hasAnchor ? (int) round($price * (100 - (int) $data['anchor_pct']) / 100) : null;
                $sale = $hasSale ? (int) round($price * (100 - (int) $data['sale_pct']) / 100) : null;

                $product->update([
                    'promo_starts_at' => $start->isFuture() ? $start : null,
                    'anchor_price_cents' => $anchor,
                    'anchor_ends_at' => $anchorEnds,
                    'sale_price_cents' => $sale,
                    'sale_ends_at' => $saleEnds,
                ]);
                $count++;
            }
        });

        AuditLog::record('pricing.countdown_applied', null, [
            'products' => $count, 'scope' => $data['scope'], 'category_id' => $data['category_id'] ?? null,
            'starts_at' => $start->toIso8601String(),
            'anchor_pct' => $data['anchor_pct'] ?? null, 'anchor_hours' => $data['anchor_hours'] ?? null,
            'sale_pct' => $data['sale_pct'] ?? null, 'sale_hours' => $data['sale_hours'] ?? null,
        ]);

        return redirect()->route('admin.pricing.edit')
            ->with('status', "Countdown pricing set on {$count} ".($count === 1 ? 'product' : 'products').'.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'in:all,category'],
            'category_id' => ['nullable', 'required_if:scope,category', 'exists:categories,id'],
        ]);

        $count = $this->scope($data)->update([
            'promo_starts_at' => null, 'anchor_price_cents' => null, 'anchor_ends_at' => null,
            'sale_price_cents' => null, 'sale_ends_at' => null,
        ]);
        AuditLog::record('pricing.countdown_cleared', null, ['products' => $count, 'scope' => $data['scope'], 'category_id' => $data['category_id'] ?? null]);

        return redirect()->route('admin.pricing.edit')
            ->with('status', "Countdown pricing removed from {$count} ".($count === 1 ? 'product' : 'products').'. They are back to their regular prices.');
    }

    private function scope(array $data): Builder
    {
        return Product::software()->live()
            ->when($data['scope'] === 'category', fn ($q) => $q->where('category_id', $data['category_id']));
    }
}
