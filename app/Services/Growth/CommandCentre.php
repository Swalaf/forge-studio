<?php

namespace App\Services\Growth;

use App\Models\AffiliateCommission;
use App\Models\Article;
use App\Models\Backlink;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Lead;
use App\Models\Order;
use App\Models\OutreachContact;
use App\Models\OutreachMessage;
use App\Models\ProductVersion;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\VideoChannel;
use App\Models\Visit;
use App\Support\ProspectSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the owner needs to know today: progress to the revenue goal, what
 * changed this week, what is broken and what waits for a decision.
 */
class CommandCentre
{
    public const GOAL_SETTING = 'monthly_goal';

    public const HEARTBEAT_SETTING = 'scheduler_seen_at';

    private const DEFAULT_GOAL = 5000;

    /**
     * @return array{goal: int, earned_cents: int, last_month_cents: int, pct: float, forecast_cents: ?int, orders: int}
     */
    public function goal(): array
    {
        $goal = max(1, (int) Setting::get(self::GOAL_SETTING, (string) self::DEFAULT_GOAL));
        $start = now()->startOfMonth();
        $earned = $this->revenue($start, now());
        $daysGone = $start->diffInSeconds(now()) / 86400;

        return [
            'goal' => $goal,
            'earned_cents' => $earned,
            'last_month_cents' => $this->revenue($start->copy()->subMonth(), $start),
            'pct' => min(100, round($earned / $goal, 1)),
            // The first days say too little about the rest of the month.
            'forecast_cents' => $daysGone >= 7 ? (int) round($earned / $daysGone * now()->daysInMonth) : null,
            'orders' => $this->paid($start, now())->count(),
        ];
    }

    /**
     * The last seven days next to the seven before them.
     *
     * @return list<array{label: string, now: int, before: int, money: bool}>
     */
    public function week(): array
    {
        $now = now();
        $week = $now->copy()->subDays(7);
        $before = $now->copy()->subDays(14);
        $row = fn (string $label, callable $count, bool $money = false) => ['label' => $label, 'now' => (int) $count($week, $now), 'before' => (int) $count($before, $week), 'money' => $money];

        return [
            $row('Visits', $this->visits(...)),
            $row('New leads', fn ($from, $to) => Lead::where('created_at', '>=', $from)->where('created_at', '<', $to)->count()),
            $row('Paid orders', fn ($from, $to) => $this->paid($from, $to)->count()),
            $row('Revenue', $this->revenue(...), true),
        ];
    }

    /**
     * Where this week's sales came from, best first.
     *
     * @return array<string, int> source => cents
     */
    public function topSources(): array
    {
        return $this->paid(now()->subDays(7), now())->selectRaw("coalesce(traffic_source, 'not tracked') as source, sum(total_cents) as cents")
            ->groupBy('source')->orderByDesc('cents')->limit(3)->pluck('cents', 'source')->map(fn ($cents) => (int) $cents)->all();
    }

    /**
     * @return list<array{count: int, label: string, url: string}>
     */
    public function waiting(): array
    {
        return array_values(array_filter([
            ['count' => Ticket::whereIn('status', ['open', 'breaching'])->count(), 'label' => 'Support tickets to answer', 'url' => route('admin.tickets.index')],
            ['count' => Booking::upcoming()->count(), 'label' => 'Calls booked with you', 'url' => route('admin.calls.index')],
            ['count' => ServiceRequest::where('status', 'open')->count(), 'label' => 'Enquiries to answer', 'url' => route('admin.requests.index')],
            ['count' => ProductVersion::where('status', 'pending')->count(), 'label' => 'Script versions to review', 'url' => route('admin.review.index')],
            ['count' => Review::where('status', 'pending')->count(), 'label' => 'Customer reviews to check', 'url' => route('admin.reviews.index', ['tab' => 'pending'])],
            ['count' => Review::where('open_reports_count', '>', 0)->count(), 'label' => 'Reported reviews', 'url' => route('admin.reviews.index', ['tab' => 'reported'])],
            ['count' => Article::where('status', 'draft')->count(), 'label' => 'Articles to read and approve', 'url' => route('admin.articles.index')],
            ['count' => OutreachMessage::whereNotNull('approved_at')->whereNull('sent_at')->count(), 'label' => 'Approved messages to send', 'url' => route('admin.outreach.index')],
            ['count' => OutreachContact::where('status', 'contacted')->whereDate('follow_up_on', '<=', today())->count(), 'label' => 'People to remind', 'url' => route('admin.outreach.index', ['status' => 'contacted'])],
            ['count' => AffiliateCommission::payable()->count(), 'label' => 'Partner commissions to pay', 'url' => route('admin.affiliates.index')],
        ], fn (array $item) => $item['count'] > 0));
    }

    /**
     * Problems, the urgent ones first. The key stays the same while a problem
     * lasts, so it is emailed once.
     *
     * @return list<array{key: string, urgent: bool, text: string, url: ?string}>
     */
    public function alerts(): array
    {
        $alerts = [...$this->serverAlerts(), ...$this->salesAlerts(), ...$this->marketingAlerts()];

        if ($reason = Setting::get(ProspectSettings::PAUSED)) {
            // A new reason is a new key, so a second stop is emailed too.
            $alerts[] = $this->alert('prospects_paused_'.md5($reason), true, 'Lead emails have stopped. '.$reason, route('admin.prospects.index'));
        }

        usort($alerts, fn (array $a, array $b) => $b['urgent'] <=> $a['urgent']);

        return $alerts;
    }

    /**
     * @return list<array{key: string, urgent: bool, text: string, url: ?string}>
     */
    private function serverAlerts(): array
    {
        $alerts = [];
        $seen = Setting::get(self::HEARTBEAT_SETTING);

        if (! $seen || Carbon::parse($seen)->lt(now()->subMinutes(15))) {
            $alerts[] = $this->alert('scheduler', true, 'Scheduled tasks are not running, so emails, video updates and payment checks have stopped. The server needs a cron job that runs "php artisan schedule:run" every minute.');
        }

        if (config('queue.default') === 'database' && DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<', now()->subMinutes(15)->timestamp)->exists()) {
            $alerts[] = $this->alert('queue', true, 'Emails are stuck in the queue. The queue worker on the server is not running.');
        }

        if ($failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count()) {
            $alerts[] = $this->alert('failed_jobs', true, $failed === 1 ? '1 background task failed in the last day. It may be an email that was not sent.' : "{$failed} background tasks failed in the last day. Some may be emails that were not sent.");
        }

        return $alerts;
    }

    /**
     * @return list<array{key: string, urgent: bool, text: string, url: ?string}>
     */
    private function salesAlerts(): array
    {
        $alerts = [];
        $week = now()->subDays(7);
        $visits = $this->visits($week, now());
        $before = $this->visits(now()->subDays(14), $week);

        if ($visits >= 20 && $this->visits(now()->subDay(), now()) === 0) {
            $alerts[] = $this->alert('no_visits', true, 'Nobody has visited in the last 24 hours, which is unusual. Check that the site opens.', route('home'));
        } elseif ($before >= 50 && $visits <= $before * 0.6) {
            $alerts[] = $this->alert('visits_down', false, 'Visits fell by '.round(100 - $visits / $before * 100).'% compared with the week before.', route('admin.growth.index', ['days' => 7]));
        }

        $checkouts = Visit::where('checkout_started_at', '>=', $week)->count();

        if ($checkouts >= 20 && $this->paid($week, now())->doesntExist()) {
            $alerts[] = $this->alert('no_payments', true, "{$checkouts} visitors opened checkout this week and nobody paid. Try a purchase yourself to check that payment works.", route('admin.orders.index'));
        }

        foreach (Coupon::running()->where('is_advertised', true)->get() as $coupon) {
            $left = $coupon->usesLeft();

            if ($left === 0) {
                $alerts[] = $this->alert('coupon_'.$coupon->id, false, "Code {$coupon->code} is fully used.", route('admin.coupons.index'));
            } elseif ($coupon->ends_at?->lt(now()->addDays(3))) {
                $alerts[] = $this->alert('coupon_'.$coupon->id, false, "Code {$coupon->code} ends {$coupon->ends_at->format('d M, H:i')} UTC.", route('admin.coupons.index'));
            }
        }

        return $alerts;
    }

    /**
     * @return list<array{key: string, urgent: bool, text: string, url: ?string}>
     */
    private function marketingAlerts(): array
    {
        $alerts = [];

        if ($lost = Backlink::where('status', 'lost')->where('lost_at', '>=', now()->subDays(30))->count()) {
            $alerts[] = $this->alert('backlinks', false, ($lost === 1 ? '1 page' : "{$lost} pages").' stopped linking to you in the last 30 days.', route('admin.backlinks.index'));
        }

        // YouTube's feed fails now and then, so only a channel that stays silent counts.
        foreach (VideoChannel::whereNotNull('sync_error')->where(fn ($query) => $query->whereNull('synced_at')->orWhere('synced_at', '<', now()->subDays(3)))->get() as $channel) {
            $alerts[] = $this->alert('channel_'.$channel->id, false, 'Videos of '.($channel->name ?: 'a YouTube channel').' could not be read.', route('admin.videos.index'));
        }

        return $alerts;
    }

    /**
     * @return array{key: string, urgent: bool, text: string, url: ?string}
     */
    private function alert(string $key, bool $urgent, string $text, ?string $url = null): array
    {
        return ['key' => $key, 'urgent' => $urgent, 'text' => $text, 'url' => $url];
    }

    private function visits(Carbon $from, Carbon $to): int
    {
        return Visit::where('created_at', '>=', $from)->where('created_at', '<', $to)->count();
    }

    private function revenue(Carbon $from, Carbon $to): int
    {
        return (int) $this->paid($from, $to)->sum('total_cents');
    }

    private function paid(Carbon $from, Carbon $to): Builder
    {
        return Order::sales()->where('paid_at', '>=', $from)->where('paid_at', '<', $to);
    }
}
