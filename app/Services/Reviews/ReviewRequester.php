<?php

namespace App\Services\Reviews;

use App\Models\Lead;
use App\Models\License;
use App\Models\Review;
use App\Models\ReviewCampaign;
use App\Models\ReviewRequest;
use App\Notifications\ReviewRequestEmail;
use App\Support\LeadOffer;
use App\Support\ReviewSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Asks customers for a review: a first email, then reminders, until they
 * review, opt out, or the last one is sent.
 */
class ReviewRequester
{
    private const MAX_PER_RUN = 60;

    /** Adds customers whose purchase or activation came after requests were switched on. */
    public function enrol(): int
    {
        $settings = ReviewSettings::all();
        if (! $settings['requests_enabled'] || ! $settings['requests_enabled_at'] || ! LeadOffer::postalAddress()) {
            return 0;
        }

        $since = Carbon::parse($settings['requests_enabled_at']);
        $byActivation = $settings['request_trigger'] === 'activation';
        $added = 0;

        $this->eligible()
            ->when($byActivation,
                fn (Builder $query) => $query->whereHas('activations', fn (Builder $query) => $query->where('activated_at', '>=', $since)),
                fn (Builder $query) => $query->where('created_at', '>=', $since))
            ->withMin('activations', 'activated_at')
            ->eachById(function (License $license) use ($byActivation, $settings, &$added): void {
                $start = Carbon::parse($byActivation ? $license->activations_min_activated_at : $license->created_at);
                $added += $this->add($license, ['status' => 'active', 'starts_at' => $start, 'next_send_at' => $start->copy()->addDays($settings['request_days'][0])]) ? 1 : 0;
            }, 200);

        return $added;
    }

    /** Paid licences whose owner has not reviewed the script and was not asked yet. */
    public function eligible(?int $productId = null): Builder
    {
        return License::query()->where('status', '!=', 'revoked')->whereNotNull('customer_id')
            ->whereHas('orderItem.order', fn (Builder $query) => $query->sales())
            ->whereHas('customer', fn (Builder $query) => $query->where('wants_review_emails', true)->where('role', 'customer'))
            ->whereHas('product', fn (Builder $query) => $query->software()->live())
            ->when($productId, fn (Builder $query) => $query->where('product_id', $productId))
            ->whereNotIn('id', ReviewRequest::whereNotNull('license_id')->select('license_id'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('reviews')->whereColumn('reviews.product_id', 'licenses.product_id')->whereColumn('reviews.customer_id', 'licenses.customer_id'))
            ->with('customer');
    }

    /** @param  array<string, mixed>  $values */
    public function add(License $license, array $values): bool
    {
        $email = Lead::normalizeEmail($license->customer->email);
        if ($this->unsubscribed($email)) {
            return false;
        }

        return ReviewRequest::firstOrCreate(['email' => $email, 'product_id' => $license->product_id], $values + [
            'license_id' => $license->id, 'customer_id' => $license->customer_id, 'name' => $license->customer->name,
        ])->wasRecentlyCreated;
    }

    public function start(ReviewCampaign $campaign): int
    {
        $campaign->update(['started_at' => now()]);

        return $campaign->requests()->where('status', 'draft')->update(['status' => 'active', 'starts_at' => now(), 'next_send_at' => now()]);
    }

    public function sendDue(): int
    {
        if (! LeadOffer::postalAddress()) {
            return 0;
        }

        $sent = 0;
        $due = ReviewRequest::where('status', 'active')->whereNotNull('email')->where('next_send_at', '<=', now())
            ->with('license.orderItem.order', 'customer', 'product', 'campaign')->orderBy('next_send_at')->limit(self::MAX_PER_RUN)->get();

        foreach ($due as $request) {
            // Automatic ones wait while requests are switched off; a started campaign goes on.
            if (! $request->campaign && ! ReviewSettings::get('requests_enabled')) {
                continue;
            }
            if ($reason = $this->stopReason($request)) {
                $request->stop($reason);
            } elseif (ReviewRequest::where('email', $request->email)->where('last_sent_at', '>', now()->subDay())->exists()) {
                // Owners of several scripts get one of these a day at most.
                $request->update(['next_send_at' => now()->addDay()]);
            } else {
                $sent += $this->send($request) ? 1 : 0;
            }
        }

        return $sent;
    }

    /** Why someone must not be asked (again), checked just before every email. */
    public function stopReason(ReviewRequest $request): ?string
    {
        return match (true) {
            $request->customer_id && Review::where('product_id', $request->product_id)->where('customer_id', $request->customer_id)->exists() => 'Already reviewed',
            $request->customer && ! $request->customer->wants_review_emails => 'Switched off in their account',
            $request->email && $this->unsubscribed($request->email) => 'Unsubscribed',
            $request->license?->isRevoked() => 'Licence revoked',
            $request->license?->orderItem?->order && $request->license->orderItem->order->status !== 'paid' => 'Order refunded or cancelled',
            $request->license?->orderItem?->order?->is_test => 'Test order',
            ! $request->product?->isLive() => 'Script no longer on sale',
            default => null,
        };
    }

    private function send(ReviewRequest $request): bool
    {
        $days = ReviewSettings::get('request_days');
        $number = $request->sent_count;
        if ($number >= count($days)) {
            $request->update(['status' => 'done', 'next_send_at' => null]);

            return false;
        }

        // Campaign customers bought long ago, so their first email goes at once and the gaps stay the same.
        $offset = isset($days[$number + 1]) ? $days[$number + 1] - ($request->review_campaign_id ? $days[0] : 0) : null;
        $next = $offset === null ? null : $request->starts_at->copy()->addDays($offset)->max(now()->addDays(2));

        // Claimed before sending, so overlapping runs cannot send the same email twice.
        $claimed = ReviewRequest::whereKey($request->id)->where('status', 'active')->where('sent_count', $number)->update([
            'sent_count' => $number + 1, 'last_sent_at' => now(), 'next_send_at' => $next, 'status' => $next ? 'active' : 'done',
        ]);
        if ($claimed) {
            Notification::route('mail', $request->email)->notify(new ReviewRequestEmail($request, $number));
        }

        return (bool) $claimed;
    }

    private function unsubscribed(string $email): bool
    {
        return Lead::where('email', Lead::normalizeEmail($email))->whereNotNull('unsubscribed_at')->exists();
    }
}
