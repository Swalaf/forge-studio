<?php

namespace App\Services\Affiliates;

use App\Models\AffiliateCommission;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AffiliateService
{
    /**
     * The user's referral code, created on first use.
     */
    public function codeFor(User $user): string
    {
        if (! $user->affiliate_code) {
            do {
                $code = Str::lower(Str::random(8));
            } while (User::where('affiliate_code', $code)->exists());

            $user->forceFill(['affiliate_code' => $code])->save();
        }

        return $user->affiliate_code;
    }

    public function linkFor(User $user, Product $product): string
    {
        return route('market.show', $product).'?ref='.$this->codeFor($user);
    }

    public static function isValidCode(?string $code): bool
    {
        return is_string($code) && preg_match('/^[a-z0-9]{4,16}$/', $code) === 1;
    }

    /**
     * Whether affiliates can earn on this product at all.
     */
    public function isEligible(Product $product): bool
    {
        return $product->affiliate_pct > 0 && ! $product->isAcquisition();
    }

    /**
     * The highest rate the owner can offer: it is paid out of their own share
     * (the studio's commission for studio originals), so it can never exceed it.
     */
    public function maxPctFor(Product $product): int
    {
        if (! $product->exists || $product->is_studio_original) {
            return 100;
        }

        return (int) ($product->author?->commission_pct ?? 0);
    }

    /**
     * Who referred this purchase, if anyone. Buyers cannot refer themselves
     * and owners cannot earn a commission on their own scripts.
     */
    public function referrerFor(Request $request, Product $product, User $buyer): ?User
    {
        $code = $request->cookie(config('affiliates.cookie'));

        if (! self::isValidCode($code) || ! $this->isEligible($product)) {
            return null;
        }

        $affiliate = User::where('affiliate_code', $code)->first();

        if (! $affiliate || $affiliate->id === $buyer->id || $affiliate->id === $product->author_id) {
            return null;
        }

        return $affiliate;
    }

    /**
     * Split a sale between the platform, the script owner and the affiliate.
     * The affiliate's cut comes out of the owner's share, so the platform's
     * commission is never reduced by an author's affiliate offer.
     *
     * @return array{commission_cents: int, author_share_cents: int, affiliate_id: int|null, affiliate_pct: int|null, affiliate_cents: int}
     */
    public function split(Product $product, int $priceCents, ?User $affiliate): array
    {
        $authorSharePct = $product->is_studio_original ? 0 : (int) $product->author->commission_pct;
        $authorShare = (int) round($priceCents * $authorSharePct / 100);
        $commission = $priceCents - $authorShare;

        if (! $affiliate) {
            return ['commission_cents' => $commission, 'author_share_cents' => $authorShare, 'affiliate_id' => null, 'affiliate_pct' => null, 'affiliate_cents' => 0];
        }

        $pct = (int) $product->affiliate_pct;
        $ownerShare = $product->is_studio_original ? $commission : $authorShare;
        $affiliateCents = min((int) round($priceCents * $pct / 100), $ownerShare);

        return [
            'commission_cents' => $product->is_studio_original ? $commission - $affiliateCents : $commission,
            'author_share_cents' => $product->is_studio_original ? $authorShare : $authorShare - $affiliateCents,
            'affiliate_id' => $affiliate->id,
            'affiliate_pct' => $pct,
            'affiliate_cents' => $affiliateCents,
        ];
    }

    /**
     * Record commissions for a newly paid order, from the rates snapshotted at checkout.
     * Idempotent: an order item never earns twice.
     */
    public function recordForPaidOrder(Order $order): void
    {
        foreach ($order->items()->whereNotNull('affiliate_id')->where('affiliate_cents', '>', 0)->get() as $item) {
            AffiliateCommission::firstOrCreate(['order_item_id' => $item->id], [
                'affiliate_id' => $item->affiliate_id,
                'order_id' => $order->id,
                'product_id' => $item->product_id,
                'rate_pct' => $item->affiliate_pct,
                'sale_cents' => $item->unit_price_cents,
                'amount_cents' => $item->affiliate_cents,
                'status' => 'pending',
                'available_at' => now()->addDays((int) config('affiliates.hold_days', 14)),
            ]);
        }
    }

    /**
     * Cancel commissions on a refunded order. Returns how many were already paid out,
     * so the admin knows to recover them by hand.
     */
    public function reverseForOrder(Order $order): int
    {
        $paidOut = AffiliateCommission::where('order_id', $order->id)->where('status', 'paid')->count();

        AffiliateCommission::where('order_id', $order->id)->where('status', '!=', 'reversed')
            ->update(['status' => 'reversed', 'reversed_at' => now()]);

        return $paidOut;
    }
}
