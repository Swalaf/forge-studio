<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\Product;
use App\Support\Nav;
use App\Support\SaleInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class CouponController extends Controller
{
    public function index(): View
    {
        return view('admin.coupons', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('coupons'),
            'products' => Product::software()->live()->orderBy('title')->get(['id', 'title']),
            'coupons' => Coupon::with('product')
                ->withCount(['orders as paid_count' => fn ($q) => $q->where('status', 'paid')])
                ->withSum(['orders as revenue_cents' => fn ($q) => $q->where('status', 'paid')], 'total_cents')
                ->withSum(['orders as given_cents' => fn ($q) => $q->where('status', 'paid')], 'discount_cents')
                ->latest()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['code' => Coupon::normalize($request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9_-]{3,40}$/', 'unique:coupons,code'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'min:1', $request->input('type') === 'percent' ? 'max:95' : 'max:10000', $request->input('type') === 'percent' ? 'integer' : 'decimal:0,2'],
            'product_id' => ['nullable', 'exists:products,id'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'timezone' => ['nullable', 'timezone'],
        ], [
            'code.regex' => 'Use 3 to 40 letters, numbers, dashes or underscores for the code.',
            'code.unique' => 'That code already exists.',
        ]);

        $endsAt = empty($data['ends_at']) ? null
            : Carbon::parse(SaleInput::toUtc($data['ends_at'], $data['timezone'] ?? config('app.timezone', 'UTC')));

        if ($endsAt?->isPast()) {
            return back()->withInput()->withErrors(['ends_at' => 'Pick an end time in the future.']);
        }

        $coupon = Coupon::create([
            'code' => $data['code'],
            'type' => $data['type'],
            'value' => $data['type'] === 'percent' ? (int) $data['value'] : (int) round($data['value'] * 100),
            'product_id' => $data['product_id'] ?? null,
            'max_uses' => $data['max_uses'] ?? null,
            'ends_at' => $endsAt,
            'once_per_customer' => $request->boolean('once_per_customer'),
            'first_purchase_only' => $request->boolean('first_purchase_only'),
            'is_advertised' => $request->boolean('is_advertised'),
        ]);
        AuditLog::record('coupon.created', $coupon, ['code' => $coupon->code, 'discount' => $coupon->label()]);

        return back()->with('status', "Code {$coupon->code} is live.");
    }

    public function toggle(Coupon $coupon): RedirectResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);
        AuditLog::record($coupon->is_active ? 'coupon.resumed' : 'coupon.paused', $coupon, ['code' => $coupon->code]);

        return back()->with('status', $coupon->code.($coupon->is_active ? ' is on again.' : ' is paused.'));
    }
}
