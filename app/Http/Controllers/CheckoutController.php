<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Webhooks\BachsWebhookController;
use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Services\Affiliates\AffiliateService;
use App\Services\BachsClient;
use App\Services\PaystackClient;
use App\Services\RevenueSplit;
use App\Support\TrafficSource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Stripe\Checkout\Session as StripeCheckoutSession;
use Stripe\Stripe;

class CheckoutController extends Controller
{
    public function __construct(private PaystackClient $paystack, private AffiliateService $affiliates, private BachsClient $bachs) {}

    public function create(Request $request, Product $product): View|Response
    {
        abort_unless($product->status === 'live', 404);
        abort_if($product->isAcquisition() && $product->acquisition_status === 'sold', 404);

        if ($request->user()->role !== 'customer') {
            return $this->customerAccountRequired($request, $product);
        }

        return view('market.checkout', [
            'product' => $product,
            'canPurchase' => $product->isAcquisition() || Storage::disk('local')->exists($product->downloadPath()),
        ]);
    }

    public function store(Request $request, Product $product): RedirectResponse|Response
    {
        abort_unless($product->status === 'live', 404);
        abort_if($product->isAcquisition() && $product->acquisition_status === 'sold', 404);

        if ($request->user()->role !== 'customer') {
            return $this->customerAccountRequired($request, $product);
        }

        $data = $request->validate([
            'license_type' => [$product->isAcquisition() ? 'nullable' : 'required', 'in:regular,extended,acquisition'],
            'gateway' => ['required', 'in:stripe,paystack,bachs'],
            'support_package' => ['nullable', 'integer', 'in:0,6,12'],
            'installation' => ['nullable', 'boolean'],
        ]);
        $supportMonths = (int) ($data['support_package'] ?? 0);
        $packages = $product->supportPackages();

        if ($supportMonths && ! isset($packages[$supportMonths])) {
            return back()->withErrors(['support_package' => 'That support package is not available for this product.']);
        }

        if ($request->boolean('installation') && ! $product->offersInstallation()) {
            return back()->withErrors(['installation' => 'Installation is not offered for this product.']);
        }

        if ($product->isAcquisition()) {
            $data['license_type'] = 'acquisition';
        }

        if ($data['license_type'] === 'extended' && ! $product->extended_price_cents) {
            return back()->withErrors(['license_type' => 'Extended license is not available for this product.']);
        }

        if (! $product->isAcquisition() && ! Storage::disk('local')->exists($product->downloadPath())) {
            return back()->withErrors(['product' => 'This release is not available for purchase yet. Please contact support.']);
        }

        if (strtoupper((string) config('services.'.$data['gateway'].'.currency')) !== 'USD') {
            return back()->withErrors(['gateway' => 'This payment method is unavailable for USD prices. Please choose another method.']);
        }

        $priceCents = match ($data['license_type']) {
            'acquisition' => $product->asking_price_cents ?? $product->price_cents,
            'extended' => $product->extended_price_cents,
            default => $product->currentPriceCents(),
        };
        $currency = config('services.'.$data['gateway'].'.currency');
        $split = $this->affiliates->split($product, $priceCents, $this->affiliates->referrerFor($request, $product, $request->user()));
        $supportCents = $supportMonths ? $packages[$supportMonths] : 0;
        $installationCents = $request->boolean('installation') ? (int) $product->installation_fee_cents : 0;
        $totalCents = $priceCents + $supportCents + $installationCents;

        // Support and installation are split like the sale, but never earn affiliate commission.
        $fees = RevenueSplit::fees($product, $supportCents + $installationCents);
        $split['commission_cents'] += $fees['commission_cents'];
        $split['author_share_cents'] += $fees['author_share_cents'];

        $order = Order::create([
            'customer_id' => $request->user()->id,
            'type' => $product->isAcquisition() ? 'acquisition' : 'product',
            'status' => 'pending',
            'payment_method' => $data['gateway'],
            'payment_gateway' => $data['gateway'],
            'currency' => $currency,
            'subtotal_cents' => $totalCents,
            'tax_cents' => 0,
            'total_cents' => $totalCents,
        ] + TrafficSource::attributes($request));

        $description = $product->title
            .($supportMonths ? ' + '.$supportMonths.' months support' : '')
            .($installationCents ? ' + installation' : '');

        $order->items()->create([
            'product_id' => $product->id,
            'description' => $description,
            'license_type' => $data['license_type'],
            'unit_price_cents' => $priceCents,
            'support_months' => $supportMonths,
            'support_cents' => $supportCents,
            'installation_cents' => $installationCents,
        ] + $split);

        $cancelUrl = $product->isAcquisition() ? route('acquisitions.show', $product) : route('market.show', $product);

        return $this->redirectToGateway($order, $data['gateway'], $description, $cancelUrl);
    }

    /**
     * Buy a 6 or 12 month support package for an existing licence.
     */
    public function renewSupport(Request $request, License $license): RedirectResponse
    {
        $this->authorize('update', $license);

        if ($license->isRevoked() || $license->isSuspended()) {
            return back()->withErrors(['license' => 'Support cannot be renewed for this licence. Please contact support.']);
        }

        $product = $license->product;
        $data = $request->validate([
            'support_package' => ['required', 'integer', 'in:6,12'],
            'gateway' => ['required', 'in:stripe,paystack,bachs'],
        ]);
        $months = (int) $data['support_package'];
        $packages = $product->supportPackages();

        if (! isset($packages[$months])) {
            return back()->withErrors(['support_package' => 'That support package is not available for this product.']);
        }

        if (strtoupper((string) config('services.'.$data['gateway'].'.currency')) !== 'USD') {
            return back()->withErrors(['gateway' => 'This payment method is unavailable for USD prices. Please choose another method.']);
        }

        $cents = $packages[$months];
        $order = Order::create([
            'customer_id' => $request->user()->id,
            'type' => 'support',
            'status' => 'pending',
            'payment_method' => $data['gateway'],
            'payment_gateway' => $data['gateway'],
            'currency' => config('services.'.$data['gateway'].'.currency'),
            'subtotal_cents' => $cents,
            'tax_cents' => 0,
            'total_cents' => $cents,
        ] + TrafficSource::attributes($request));

        $description = $product->title.' — '.$months.' months support';
        $order->items()->create([
            'kind' => 'support',
            'product_id' => $product->id,
            'license_id' => $license->id,
            'description' => $description,
            'license_type' => $license->license_type,
            'unit_price_cents' => 0,
            'support_months' => $months,
            'support_cents' => $cents,
        ] + RevenueSplit::fees($product, $cents));

        return $this->redirectToGateway($order, $data['gateway'], $description, route('account.licenses.show', $license));
    }

    /**
     * Purchases, licences and downloads live in the customer account area, so admins and
     * developers are told plainly to buy with a customer account instead of seeing a bare 403.
     */
    private function customerAccountRequired(Request $request, Product $product): Response
    {
        return response()->view('market.checkout-customer-only', [
            'product' => $product,
            'role' => $request->user()->role === 'author' ? 'developer' : $request->user()->role,
        ], 403);
    }

    private function redirectToGateway(Order $order, string $gateway, string $name, string $cancelUrl): RedirectResponse
    {
        return match ($gateway) {
            'stripe' => $this->redirectToStripe($order, $name, $cancelUrl),
            'bachs' => $this->redirectToBachs($order, $name, $cancelUrl),
            default => $this->redirectToPaystack($order),
        };
    }

    public function success(Order $order): View
    {
        $this->authorize('view', $order);

        // Bachs redirects back with ?checkout_id; confirm with their API in case the webhook is slow.
        if ($order->payment_gateway === 'bachs' && in_array($order->status, Order::AWAITING_PAYMENT, true) && $this->bachs->isConfigured()) {
            try {
                BachsWebhookController::fulfilIfCompleted($order, $this->bachs);
                $order->refresh();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return view('market.checkout-success', ['order' => $order->load('items.product')]);
    }

    private function redirectToStripe(Order $order, string $name, string $cancelUrl): RedirectResponse
    {
        if (! config('services.stripe.secret')) {
            $order->delete();

            return back()->withErrors(['gateway' => 'Card payments are not configured yet. Please try another payment method or contact us.']);
        }

        Stripe::setApiKey(config('services.stripe.secret'));

        $session = StripeCheckoutSession::create([
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'customer_email' => $order->customer->email,
            'line_items' => [[
                'price_data' => [
                    'currency' => $order->currency,
                    'unit_amount' => $order->total_cents,
                    'product_data' => ['name' => $name],
                ],
                'quantity' => 1,
            ]],
            'metadata' => ['order_id' => $order->id],
            'success_url' => route('checkout.success', $order),
            'cancel_url' => $cancelUrl,
        ]);

        $order->update(['gateway_reference' => $session->id]);

        return redirect()->away($session->url);
    }

    private function redirectToPaystack(Order $order): RedirectResponse
    {
        if (! config('services.paystack.secret_key')) {
            $order->delete();

            return back()->withErrors(['gateway' => 'Paystack is not configured yet. Please try another payment method or contact us.']);
        }

        $reference = 'FM-'.$order->id.'-'.Str::upper(Str::random(8));

        $response = $this->paystack->initialize([
            'email' => $order->customer->email,
            'amount' => $order->total_cents,
            'currency' => $order->currency,
            'reference' => $reference,
            'callback_url' => route('checkout.success', $order),
            'metadata' => ['order_id' => $order->id],
        ]);

        $order->update(['gateway_reference' => $reference]);

        return redirect()->away($response['data']['authorization_url']);
    }

    private function redirectToBachs(Order $order, string $name, string $cancelUrl): RedirectResponse
    {
        if (! $this->bachs->isConfigured()) {
            $order->delete();

            return back()->withErrors(['gateway' => 'Bachs is not configured yet. Please try another payment method or contact us.']);
        }

        try {
            $session = $this->bachs->createCheckoutSession(array_filter([
                // No catalogue product: charge the exact order total in USD. The customer can pay by
                // card, NGN bank transfer, mobile money or crypto at the live rate.
                'pricing' => ['currency' => 'USD', 'amount' => number_format($order->total_cents / 100, 2, '.', '')],
                'billing_currency' => config('services.bachs.billing_currency') ?: null,
                'payment_method_types' => array_values(array_filter(array_map('trim', explode(',', (string) config('services.bachs.payment_methods'))))) ?: null,
                'customer' => array_filter(['email' => $order->customer->email, 'name' => $order->customer->name]),
                'success_url' => route('checkout.success', $order),
                'cancel_url' => $cancelUrl,
                'reference' => 'FM-'.$order->id.'-'.Str::upper(Str::random(8)),
                'metadata' => ['order_id' => (string) $order->id, 'description' => Str::limit($name, 200, '')],
                'expires_in_minutes' => 120,
            ], fn ($value) => $value !== null));
        } catch (\Throwable $e) {
            report($e);
            $order->delete();

            return back()->withErrors(['gateway' => 'Bachs could not start the payment. Please try again or choose another method.']);
        }

        $order->update(['gateway_reference' => $session['checkout_id']]);

        return redirect()->away($session['checkout_url']);
    }
}
