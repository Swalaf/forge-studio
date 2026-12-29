<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AffiliateCommission;
use App\Models\AuditLog;
use App\Models\Order;
use App\Services\Affiliates\AffiliateService;
use App\Services\PaystackClient;
use App\Services\Reviews\MarketplaceStats;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Stripe\Checkout\Session as StripeCheckoutSession;
use Stripe\Refund as StripeRefund;
use Stripe\Stripe;

class OrderController extends Controller
{
    public function __construct(private PaystackClient $paystack) {}

    public function index(Request $request): View
    {
        $tab = $request->string('tab')->value() ?: 'all';
        $query = Order::with('customer');
        match ($tab) {
            'product' => $query->where('type', 'product'),
            'service' => $query->where('type', 'service'),
            'refunds' => $query->where('status', 'refunded'),
            'disputes' => $query->where('status', 'disputed'),
            default => null,
        };
        $orders = $query->latest()->paginate(10)->withQueryString();

        $rows = $orders->getCollection()->map(fn ($o) => [
            'title' => $o->order_number, 'meta' => $o->created_at->format('d M Y').' · '.($o->payment_method ?? 'card'),
            'b' => $o->customer->company ?: $o->customer->name,
            'c' => $o->totalFormatted(),
            'status' => $o->is_test ? 'Test' : str($o->status)->headline(),
            'tone' => $o->is_test ? 'info' : match ($o->status) {
                'paid' => 'ok', 'pending' => 'wait', 'refunded' => 'info', 'disputed', 'failed', 'underpaid' => 'bad', default => 'info'
            },
            'primary' => ['label' => 'View', 'url' => route('admin.orders.show', $o)],
        ]);

        return view('dashboard.table', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('orders'),
            'crumb' => 'Commerce', 'title' => 'Orders & refunds', 'subtitle' => 'Product sales, service invoices, disputes and refund requests. Test orders do not count as revenue.',
            'stats' => [
                ['k' => 'Orders (30d)', 'v' => (string) Order::where('is_test', false)->where('created_at', '>=', now()->subDays(30))->count(), 'tone' => 'ok'],
                ['k' => 'Gross revenue', 'v' => '$'.number_format(Order::sales()->sum('total_cents') / 100, 0), 'tone' => 'ok'],
                ['k' => 'Refunds', 'v' => (string) Order::where('status', 'refunded')->count()],
                ['k' => 'Disputes', 'v' => (string) Order::where('status', 'disputed')->count(), 'tone' => Order::where('status', 'disputed')->count() ? 'wait' : 'ok'],
            ],
            'tabs' => collect(['all' => 'All', 'product' => 'Product sales', 'service' => 'Service invoices', 'refunds' => 'Refunds', 'disputes' => 'Disputes'])
                ->map(fn ($label, $key) => ['label' => $label, 'active' => $tab === $key])->values(),
            'colA' => 'Order', 'colB' => 'Customer', 'colC' => 'Amount',
            'rows' => $rows, 'pagination' => $orders->links(),
        ]);
    }

    public function show(Order $order): View
    {
        return view('admin.order-show', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('orders'),
            'order' => $order->load('items.product', 'customer'),
        ]);
    }

    public function refund(Order $order): RedirectResponse
    {
        if ($order->status !== 'paid') {
            return back()->withErrors(['refund' => 'Only paid orders can be refunded.']);
        }

        // Demo/seeded orders have no real gateway charge behind them — skip straight to the local flip.
        if ($order->gateway_reference && $order->payment_gateway) {
            try {
                match ($order->payment_gateway) {
                    'stripe' => $this->refundViaStripe($order),
                    'paystack' => $this->paystack->refund($order->gateway_reference),
                    default => null,
                };
            } catch (\Throwable $e) {
                report($e);

                return back()->withErrors(['refund' => 'The payment gateway rejected the refund: '.$e->getMessage()]);
            }
        }

        $order->update(['status' => 'refunded']);
        MarketplaceStats::refreshForOrder($order);
        $paidOut = app(AffiliateService::class)->reverseForOrder($order);
        AuditLog::record('order.refunded', $order, ['affiliate_commissions_already_paid' => $paidOut]);

        return back()->with('status', $order->order_number.' refunded.'
            .($order->payment_gateway === 'bachs' ? ' Bachs refunds are issued from the Bachs dashboard; send the money back there.' : '')
            .($paidOut ? ' Its affiliate commission was already paid out; recover it from the affiliate manually.' : ''));
    }

    /** Labels one of the owner's own test purchases, or takes the label off. The licence keeps working. */
    public function toggleTest(Order $order): RedirectResponse
    {
        $isTest = ! $order->is_test;
        if ($isTest && AffiliateCommission::where('order_id', $order->id)->where('status', '!=', 'reversed')->exists()) {
            return back()->withErrors(['test' => 'An affiliate earned a commission on this order. Refund the order instead, so the commission is cancelled.']);
        }

        $order->forceFill(['is_test' => $isTest])->save();
        MarketplaceStats::refreshForOrder($order);
        AuditLog::record($isTest ? 'order.marked_test' : 'order.unmarked_test', $order);

        return back()->with('status', $order->order_number.($isTest ? ' is now a test order. It no longer counts as revenue or a sale.' : ' counts as a normal order again.'));
    }

    private function refundViaStripe(Order $order): void
    {
        Stripe::setApiKey(config('services.stripe.secret'));

        $session = StripeCheckoutSession::retrieve($order->gateway_reference);
        StripeRefund::create(['payment_intent' => $session->payment_intent]);
    }
}
