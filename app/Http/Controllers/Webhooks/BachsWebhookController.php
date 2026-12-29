<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Notifications\PaymentNotCompleted;
use App\Services\Affiliates\AffiliateService;
use App\Services\BachsClient;
use App\Services\Reviews\MarketplaceStats;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class BachsWebhookController extends Controller
{
    public function __invoke(Request $request, BachsClient $bachs): Response
    {
        if (! $bachs->verifyWebhookSignature(
            $request->getContent(),
            $request->header('X-Bachs-Signature-V2'),
            $request->header('X-Bachs-Signature'),
            $request->header('X-Bachs-Timestamp'),
        )) {
            Log::warning('Bachs webhook signature verification failed.');

            return response('invalid signature', 400);
        }

        $payload = $request->json()->all();
        $type = $payload['type'] ?? null;
        $checkoutId = $payload['data']['checkout_id'] ?? null;
        $order = $checkoutId ? Order::where('payment_gateway', 'bachs')->where('gateway_reference', $checkoutId)->first() : null;

        if (! $order) {
            return response('ok', 200);
        }

        match ($type) {
            // Either can arrive first; fulfilment is idempotent.
            'collection.succeeded', 'checkout.completed' => self::fulfilIfCompleted($order, $bachs),
            'collection.failed' => $this->markUnpaid($order, 'failed', ['pending']),
            'collection.underpaid' => $this->markUnpaid($order, 'underpaid', ['pending', 'failed']),
            'checkout.expired' => $this->markUnpaid($order, 'expired', ['pending', 'failed']),
            'refund.paid' => $this->markRefunded($order, $payload),
            default => null,
        };

        return response('ok', 200);
    }

    /**
     * Record a payment that didn't complete and tell the buyer once. A failed attempt is not
     * final: the buyer can retry on the same checkout, and a later success still fulfils.
     *
     * @param  list<string>  $from
     */
    private function markUnpaid(Order $order, string $status, array $from): void
    {
        $updated = Order::whereKey($order->id)->whereIn('status', $from)->update(['status' => $status]);

        if ($updated) {
            AuditLog::record('order.payment_'.$status, $order, ['gateway' => 'bachs']);
            $order->refresh()->customer?->notify(new PaymentNotCompleted($order, $status));
        }
    }

    /**
     * A refund issued from the Bachs dashboard: mirror it on the order and cancel affiliate commission.
     *
     * @param  array<string, mixed>  $payload
     */
    private function markRefunded(Order $order, array $payload): void
    {
        if (! Order::whereKey($order->id)->where('status', 'paid')->update(['status' => 'refunded'])) {
            return;
        }

        MarketplaceStats::refreshForOrder($order);
        $paidOut = app(AffiliateService::class)->reverseForOrder($order);
        AuditLog::record('order.refunded', $order, [
            'gateway' => 'bachs', 'event_id' => $payload['id'] ?? null, 'affiliate_commissions_already_paid' => $paidOut,
        ]);
    }

    /**
     * Re-checks the checkout with the Bachs API before fulfilling, so a forged or
     * replayed event can never release a licence on its own.
     */
    public static function fulfilIfCompleted(Order $order, BachsClient $bachs): bool
    {
        if (! in_array($order->status, Order::AWAITING_PAYMENT, true) || ! $order->gateway_reference) {
            return false;
        }

        $session = $bachs->retrieveCheckoutSession($order->gateway_reference);

        if (($session['status'] ?? null) !== 'completed') {
            return false;
        }

        app(FulfillsPaidOrder::class)->handle($order);

        return true;
    }
}
