<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Bundle;
use App\Models\Product;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BundleController extends Controller
{
    public function index(): View
    {
        return $this->page(null);
    }

    public function edit(Bundle $bundle): View
    {
        return $this->page($bundle);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Bundle);
    }

    public function update(Request $request, Bundle $bundle): RedirectResponse
    {
        return $this->save($request, $bundle);
    }

    private function page(?Bundle $editing): View
    {
        return view('admin.bundles', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('bundles'),
            'editing' => $editing?->load('products'),
            'bundles' => Bundle::with('products')->latest()->get(),
            'products' => Product::software()->live()->orderBy('title')->get(),
        ]);
    }

    private function save(Request $request, Bundle $bundle): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:3000'],
            'price' => ['required', 'numeric', 'min:1', 'max:100000', 'decimal:0,2'],
            'products' => ['required', 'array', 'min:2'],
            'products.*' => ['integer', 'distinct', Rule::exists('products', 'id')->where('status', 'live')->where('listing_type', 'software')],
        ], ['products.required' => 'Pick at least two scripts.', 'products.min' => 'Pick at least two scripts.']);

        $priceCents = (int) round($data['price'] * 100);
        $separateCents = Product::findMany($data['products'])->sum(fn (Product $product) => $product->currentPriceCents());

        if ($priceCents >= $separateCents) {
            return back()->withInput()->withErrors(['price' => 'The bundle must cost less than its scripts bought separately ('.Product::money($separateCents).' today).']);
        }

        DB::transaction(function () use ($request, $bundle, $data, $priceCents): void {
            $bundle->fill([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'price_cents' => $priceCents,
                'is_live' => $request->boolean('is_live'),
            ]);
            // The address stays the same after creation so shared links keep working.
            $bundle->slug ??= Str::slug($data['title']).'-'.Str::lower(Str::random(5));
            $bundle->save();
            $bundle->products()->sync($data['products']);
        });
        AuditLog::record('bundle.saved', $bundle, ['price_cents' => $priceCents, 'live' => $bundle->is_live]);

        return redirect()->route('admin.bundles.index')->with('status', 'Bundle saved.');
    }
}
