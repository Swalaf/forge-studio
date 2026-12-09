<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\BachsClient;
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

        // collection.succeeded and checkout.completed can arrive in either order; fulfilment is idempotent.
        if (in_array($payload['type'] ?? null, ['collection.succeeded', 'checkout.completed'], true)) {
            $checkoutId = $payload['data']['checkout_id'] ?? null;
            $order = $checkoutId ? Order::where('payment_gateway', 'bachs')->where('gateway_reference', $checkoutId)->first() : null;

            if ($order) {
                self::fulfilIfCompleted($order, $bachs);
            }
        }

        return response('ok', 200);
    }

    /**
     * Re-checks the checkout with the Bachs API before fulfilling, so a forged or
     * replayed event can never release a licence on its own.
     */
    public static function fulfilIfCompleted(Order $order, BachsClient $bachs): bool
    {
        if ($order->status !== 'pending' || ! $order->gateway_reference) {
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
