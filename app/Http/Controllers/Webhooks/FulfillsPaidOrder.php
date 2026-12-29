<?php

namespace App\Http\Controllers\Webhooks;

use App\Models\InstallationRequest;
use App\Models\License;
use App\Models\Order;
use App\Models\OrderItem;
use App\Notifications\OrderConfirmed;
use App\Services\Affiliates\AffiliateService;
use App\Services\Leads\LeadRecorder;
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
    public function __construct(private LicenseKeyGenerator $keys, private LicenseManager $manager, private AffiliateService $affiliates, private LeadRecorder $leads) {}

    public function handle(Order $order): void
    {
        $fulfilled = DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || ! in_array($locked->status, Order::AWAITING_PAYMENT, true)) {
                return false;
            }

            $locked->update(['status' => 'paid', 'paid_at' => now()]);
            $this->affiliates->recordForPaidOrder($locked);

            foreach ($locked->items as $item) {
                if (! $item->product_id) {
                    continue;
                }

                if ($item->kind === 'support') {
                    $this->extendSupport($item, $locked);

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
                    'support_until' => now()->addMonths((int) config('support.free_months', 1) + (int) $item->support_months),
                    'status' => 'active',
                ]);
                $license->events()->create(['event' => 'issued', 'meta' => ['source' => 'checkout', 'order' => $locked->order_number]]);

                if ($item->installation_cents > 0) {
                    InstallationRequest::firstOrCreate(['order_item_id' => $item->id], [
                        'license_id' => $license->id,
                        'product_id' => $product->id,
                        'customer_id' => $locked->customer_id,
                        'owner_id' => $product->author_id,
                        'status' => 'awaiting_details',
                    ]);
                }

                $product->increment('sales_count');
            }

            return true;
        });

        if ($fulfilled) {
            $order->refresh()->customer->notify(new OrderConfirmed($order));
            $this->leads->recordSafely($order->customer->email, 'checkout', $order->customer->name, $order->customer);
        }
    }

    /**
     * A paid support package extends from today, or from the current end date if support is still running.
     */
    private function extendSupport(OrderItem $item, Order $order): void
    {
        $license = $item->renewsLicense()->lockForUpdate()->first();

        if (! $license) {
            return;
        }

        $from = $license->hasActiveSupport() ? $license->support_until->copy() : now();
        $license->update([
            'support_until' => $from->addMonths((int) $item->support_months),
            'status' => in_array($license->status, ['expiring', 'lapsed'], true) ? 'active' : $license->status,
        ]);
        $license->events()->create(['event' => 'support_renewed', 'meta' => ['months' => $item->support_months, 'order' => $order->order_number]]);
    }
}
