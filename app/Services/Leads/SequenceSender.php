<?php

namespace App\Services\Leads;

use App\Models\EmailSend;
use App\Models\EmailStep;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Product;
use App\Notifications\SequenceEmail;
use App\Support\LeadOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Sends each switched-on email to the people it is due for: once per lead or
 * order, never to anyone unsubscribed, and at most one a day per person.
 */
class SequenceSender
{
    /** Only people who became due this recently, so switching an email on never mails old contacts. */
    private const CATCH_UP_DAYS = 3;

    private const MAX_PER_STEP = 100;

    public function sendDue(): int
    {
        if (! LeadOffer::postalAddress()) {
            return 0;
        }

        return EmailStep::where('is_enabled', true)->orderBy('delay_hours')->get()
            ->sum(fn (EmailStep $step) => $this->sendStep($step));
    }

    private function sendStep(EmailStep $step): int
    {
        $sent = 0;

        foreach ($this->recipients($step) as $recipient) {
            if ($sent >= self::MAX_PER_STEP) {
                break;
            }

            $email = Lead::normalizeEmail($recipient['email']);

            if (! $this->mayEmail($email)) {
                continue;
            }

            // The unique row is claimed first, so overlapping runs cannot send twice.
            $claimed = EmailSend::query()->insertOrIgnore([
                'email_step_id' => $step->id, 'email' => $email, 'reference' => $recipient['reference'], 'created_at' => now(),
            ]);

            if ($claimed) {
                Notification::route('mail', $email)->notify(new SequenceEmail($step->key, $email, $recipient['values'], $recipient['url']));
                $sent++;
            }
        }

        return $sent;
    }

    private function mayEmail(string $email): bool
    {
        return ! Lead::where('email', $email)->whereNotNull('unsubscribed_at')->exists()
            && ! EmailSend::where('email', $email)->where('created_at', '>', now()->subDay())->exists();
    }

    /**
     * @return Collection<int, array{email: string, reference: string, values: array<string, string>, url: string}>
     */
    private function recipients(EmailStep $step): Collection
    {
        return (match ($step->sequence) {
            'welcome' => $this->due(Lead::subscribed(), $step, 'confirmed_at')->map(fn (Lead $lead) => [
                'email' => $lead->email, 'reference' => 'lead-'.$lead->id,
                'values' => ['name' => $this->firstName($lead->name)], 'url' => route('market.browse'),
            ]),
            'abandoned' => $this->due($this->productOrders()->whereIn('status', ['pending', 'failed', 'expired']), $step, 'created_at')
                ->reject(fn (Order $order) => $order->customer->orders()->where('id', '>', $order->id)->exists()
                    || $order->customer->orders()->where('status', 'paid')->where('paid_at', '>=', $order->created_at)->exists())
                ->map(fn (Order $order) => $this->forOrder($order)),
            'post_purchase' => $this->due($this->productOrders()->where('status', 'paid'), $step, 'paid_at')
                ->map(fn (Order $order) => $this->forOrder($order)),
            'upsell' => $this->due($this->productOrders()->where('status', 'paid'), $step, 'paid_at')
                ->map(fn (Order $order) => $this->suggestion($order)),
            'win_back' => $this->due($this->productOrders()->where('status', 'paid'), $step, 'paid_at')
                ->reject(fn (Order $order) => $order->customer->orders()->where('status', 'paid')->where('paid_at', '>', $order->paid_at)->exists())
                ->map(fn (Order $order) => ['url' => route('market.browse')] + $this->forOrder($order)),
            default => collect(),
        })->filter()->values();
    }

    /**
     * Not yet sent, and past the delay by no more than the catch-up period.
     */
    private function due(Builder $query, EmailStep $step, string $column): Collection
    {
        $latest = now()->subHours($step->delay_hours);
        $prefix = $query->getModel() instanceof Lead ? 'lead-' : 'order-';
        $done = EmailSend::where('email_step_id', $step->id)->where('created_at', '>', now()->subDays(self::CATCH_UP_DAYS + 1))
            ->pluck('reference')->map(fn (string $reference) => (int) Str::after($reference, $prefix));

        return $query->whereBetween($column, [$latest->copy()->subDays(self::CATCH_UP_DAYS), $latest])
            ->whereNotIn('id', $done)->orderBy($column)->limit(self::MAX_PER_STEP * 5)->get();
    }

    private function productOrders(): Builder
    {
        return Order::query()->where('type', 'product')->whereHas('customer')
            ->whereHas('items.product')->with('customer', 'items.product', 'bundle');
    }

    /**
     * @return array{email: string, reference: string, values: array<string, string>, url: string}
     */
    private function forOrder(Order $order): array
    {
        $product = $order->items->first()->product;

        return [
            'email' => $order->customer->email,
            'reference' => 'order-'.$order->id,
            'values' => ['name' => $this->firstName($order->customer->name), 'product' => $order->bundle?->title ?? $product->title],
            'url' => $order->bundle ? route('bundles.show', $order->bundle) : route('market.show', $product),
        ];
    }

    /**
     * @return array{email: string, reference: string, values: array<string, string>, url: string}|null
     */
    private function suggestion(Order $order): ?array
    {
        $bought = $order->items->first()->product;
        $next = Product::software()->live()
            ->whereNotIn('id', $order->customer->licenses()->select('product_id'))
            ->whereKeyNot($bought->id)
            ->orderByRaw('case when category_id = ? then 0 else 1 end', [$bought->category_id])
            ->orderByDesc('sales_count')->first();

        if (! $next) {
            return null;
        }

        $recipient = $this->forOrder($order);
        $recipient['values']['suggestion'] = $next->title;

        return ['url' => route('market.show', $next)] + $recipient;
    }

    private function firstName(?string $name): string
    {
        // Letters only: names are typed by visitors and end up in an email from us.
        return Str::limit(preg_replace('/[^\pL\pM\'-]/u', '', Str::before(trim((string) $name), ' ')), 30, '') ?: 'there';
    }
}
