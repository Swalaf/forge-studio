<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Visit;
use App\Support\Nav;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Where visitors come from, how far they get and what they spend,
 * plus how much traffic a revenue target needs.
 */
class GrowthController extends Controller
{
    private const PERIODS = [7, 30, 90];

    private const DEFAULT_CONVERSION_PCT = 1.0;

    /** Below this many visits the real conversion rate is mostly noise. */
    private const MIN_VISITS_FOR_RATE = 500;

    public function __invoke(Request $request): View
    {
        $input = $request->validate([
            'days' => ['nullable', 'integer', 'in:'.implode(',', self::PERIODS)],
            'order_value' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'conversion' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
        ]);
        $days = (int) ($input['days'] ?? 30);
        $since = now()->subDays($days);

        $visits = $this->visits($since)->count();
        $paidOrders = $this->paidOrders($since)->count();
        $attributedOrders = $this->paidOrders($since)->whereNotNull('traffic_source')->count();
        $revenueCents = (int) $this->paidOrders($since)->sum('total_cents');
        $leads = $this->signups($since)->count() + $this->enquiries($since)->count();

        $averageOrder = $paidOrders ? $revenueCents / $paidOrders / 100 : null;
        $conversion = $visits ? $attributedOrders / $visits * 100 : null;

        $orderValue = (float) ($input['order_value'] ?? round($averageOrder ?? $this->typicalPrice(), 2));
        $hasReliableRate = $visits >= self::MIN_VISITS_FOR_RATE && $conversion > 0;
        $rate = (float) ($input['conversion'] ?? ($hasReliableRate ? max(0.01, round($conversion, 2)) : self::DEFAULT_CONVERSION_PCT));

        return view('admin.growth', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('growth'),
            'days' => $days,
            'periods' => self::PERIODS,
            'stats' => [
                ['k' => 'Visits', 'v' => number_format($visits)],
                ['k' => 'Leads', 'v' => number_format($leads)],
                ['k' => 'Paid orders', 'v' => number_format($paidOrders)],
                ['k' => 'Revenue', 'v' => '$'.number_format($revenueCents / 100, 2)],
                ['k' => 'Visits that buy', 'v' => $conversion === null ? '—' : number_format($conversion, 2).'%'],
                ['k' => 'Average order', 'v' => $averageOrder === null ? '—' : '$'.number_format($averageOrder, 2)],
            ],
            'funnel' => $this->funnel($since, $visits, $attributedOrders),
            'sources' => $this->breakdown($since, ['source', 'medium']),
            'campaigns' => $this->breakdown($since, ['source', 'campaign', 'content'], 'campaign'),
            'landingPages' => $this->visits($since)->selectRaw('landing_path, count(*) as total')
                ->groupBy('landing_path')->orderByDesc('total')->take(8)->get(),
            'orderValue' => $orderValue,
            'conversion' => $rate,
            'hasReliableRate' => $hasReliableRate,
            'targets' => $this->targets($orderValue, $rate),
            'monthlyVisits' => (int) round($visits / $days * 30),
        ]);
    }

    /**
     * @return list<array{label: string, count: int, pct: float}>
     */
    private function funnel(Carbon $since, int $visits, int $orders): array
    {
        $steps = [
            'Visited the site' => $visits,
            'Viewed a product' => $this->visits($since)->whereNotNull('product_viewed_at')->count(),
            'Opened checkout' => $this->visits($since)->whereNotNull('checkout_started_at')->count(),
            'Paid' => $orders,
        ];

        return collect($steps)->map(fn (int $count, string $label) => [
            'label' => $label,
            'count' => $count,
            'pct' => $visits ? min(100, round($count / $visits * 100, 1)) : 0.0,
        ])->values()->all();
    }

    /**
     * Visits, leads, orders and revenue grouped by the given source fields.
     *
     * @param  list<string>  $fields
     * @return Collection<int, array{label: string, visits: int, leads: int, orders: int, revenue_cents: int}>
     */
    private function breakdown(Carbon $since, array $fields, ?string $required = null): Collection
    {
        $rows = [];
        $collect = function (Builder $query, string $prefix, string $metric) use (&$rows, $fields, $required): void {
            $columns = array_map(fn (string $field) => $prefix.$field, $fields);
            $results = $query->toBase()->select($columns)->selectRaw('count(*) as total')
                ->when($metric === 'orders', fn ($q) => $q->selectRaw('sum(total_cents) as revenue'))
                ->when($required, fn ($q) => $q->whereNotNull($prefix.$required))
                ->groupBy($columns)->get();

            foreach ($results as $result) {
                $label = collect($columns)->map(fn (string $column) => $result->{$column})->filter()->implode(' / ') ?: 'Not tracked';
                $rows[$label] ??= ['label' => $label, 'visits' => 0, 'leads' => 0, 'orders' => 0, 'revenue_cents' => 0];
                $rows[$label][$metric] += (int) $result->total;
                $rows[$label]['revenue_cents'] += (int) ($result->revenue ?? 0);
            }
        };

        $collect($this->visits($since), '', 'visits');
        $collect($this->signups($since), 'traffic_', 'leads');
        $collect($this->enquiries($since), 'traffic_', 'leads');
        $collect($this->paidOrders($since), 'traffic_', 'orders');

        return collect($rows)->sortBy([['revenue_cents', 'desc'], ['visits', 'desc']])->take(15)->values();
    }

    /**
     * @return list<array{revenue: int, orders: int, visits: int}>
     */
    private function targets(float $orderValue, float $conversionPct): array
    {
        return array_map(function (int $revenue) use ($orderValue, $conversionPct): array {
            $orders = (int) ceil($revenue / $orderValue);

            return ['revenue' => $revenue, 'orders' => $orders, 'visits' => (int) ceil(round($orders * 100 / $conversionPct, 4))];
        }, [5000, 10000]);
    }

    /** The median, so one very expensive product does not make the target look easy. */
    private function typicalPrice(): float
    {
        $prices = Product::software()->live()->get()->map(fn (Product $product) => $product->currentPriceCents());

        return max(1, ($prices->median() ?? 2000) / 100);
    }

    private function visits(Carbon $since): Builder
    {
        return Visit::query()->where('created_at', '>=', $since);
    }

    private function signups(Carbon $since): Builder
    {
        return User::query()->where('role', 'customer')->where('created_at', '>=', $since);
    }

    private function enquiries(Carbon $since): Builder
    {
        return ServiceRequest::query()->where('created_at', '>=', $since);
    }

    private function paidOrders(Carbon $since): Builder
    {
        return Order::query()->where('status', 'paid')->where('paid_at', '>=', $since);
    }
}
