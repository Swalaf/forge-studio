<?php

namespace App\Http\Controllers\Webhooks;

use App\Models\License;
use App\Models\Order;
use App\Notifications\OrderConfirmed;
use App\Services\Affiliates\AffiliateService;
use App\Services\Licensing\LicenseKeyGenerator;
use App\Services\Licensing\LicenseManager;
use Illuminate\Support\Facades\DB;

/**
 * Shared by both gateway webhooks so a product purchase is fulfilled the same
 * way regardless of which processor collected the payment. Wrapped in a
 * row-locked transaction because gateways retry webhook delivery — this
 * makes fulfillment idempotent even if the same event arrives twice.
 */
class FulfillsPaidOrder
{
    public function __construct(private LicenseKeyGenerator $keys, private LicenseManager $manager, private AffiliateService $affiliates) {}

    public function handle(Order $order): void
    {
        $fulfilled = DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== 'pending') {
                return false;
            }

            $locked->update(['status' => 'paid', 'paid_at' => now()]);
            $this->affiliates->recordForPaidOrder($locked);

            foreach ($locked->items as $item) {
                if (! $item->product_id) {
                    continue;
                }

                $product = $item->product()->lockForUpdate()->first();

                if (! $product) {
                    continue;
                }

                if ($product->isAcquisition()) {
                    if ($product->acquisition_status === 'sold') {
                        continue;
                    }

                    $product->update([
                        'acquisition_status' => 'pending_transfer',
                        'sold_to_user_id' => $locked->customer_id,
                        'sales_count' => $product->sales_count + 1,
                    ]);

                    continue;
                }

                $licenseType = $item->license_type ?? 'regular';

                $license = License::create([
                    'order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'customer_id' => $locked->customer_id,
                    'licensee_name' => $locked->customer?->name,
                    'licensee_email' => $locked->customer?->email,
                    'purchase_reference' => $locked->order_number,
                    'license_key' => $this->keys->generate(),
                    'license_type' => $licenseType,
                    'term' => 'lifetime',
                    'max_activations' => $this->manager->defaultActivations($licenseType),
                    'grace_days' => (int) config('licensing.default_grace_days', 7),
                    'support_until' => now()->addYear(),
                    'status' => 'active',
                ]);
                $license->events()->create(['event' => 'issued', 'meta' => ['source' => 'checkout', 'order' => $locked->order_number]]);

                $product->increment('sales_count');
            }

            return true;
        });

        if ($fulfilled) {
            $order->refresh()->customer->notify(new OrderConfirmed($order));
        }
    }
}
