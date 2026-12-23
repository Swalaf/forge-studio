<?php

namespace App\Console\Commands;

use App\Http\Controllers\Webhooks\BachsWebhookController;
use App\Models\Order;
use App\Services\BachsClient;
use Illuminate\Console\Command;

/**
 * Safety net for missed Bachs webhooks: asks Bachs about every recent order
 * that is still waiting for payment and fulfils the ones Bachs says are paid.
 * Safe to run any time; fulfilment only happens once per order.
 */
class ReconcileBachsOrders extends Command
{
    protected $signature = 'orders:reconcile-bachs {--days=14 : How far back to look}';

    protected $description = 'Check unpaid Bachs orders with Bachs and fulfil any that were actually paid';

    public function handle(BachsClient $bachs): int
    {
        if (! config('services.bachs.secret_key')) {
            $this->warn('Bachs is not configured (BACHS_SECRET_KEY is empty). Nothing to check.');

            return self::SUCCESS;
        }

        $orders = Order::where('payment_gateway', 'bachs')
            ->whereIn('status', Order::AWAITING_PAYMENT)
            ->whereNotNull('gateway_reference')
            ->where('created_at', '>=', now()->subDays(max(1, (int) $this->option('days'))))
            ->orderBy('id')
            ->get();

        $fulfilled = 0;
        $errors = 0;
        foreach ($orders as $order) {
            try {
                if (BachsWebhookController::fulfilIfCompleted($order, $bachs)) {
                    $fulfilled++;
                    $this->line("Fulfilled order {$order->order_number} (paid on Bachs).");
                }
            } catch (\Throwable $e) {
                $errors++;
                report($e);
                $this->error("Could not check order {$order->order_number}: {$e->getMessage()}");
            }
        }

        $this->info("Checked {$orders->count()} unpaid Bachs ".str('order')->plural($orders->count()).": {$fulfilled} fulfilled".($errors ? ", {$errors} could not be checked" : '').'.');

        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
