<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVersion;
use App\Services\Affiliates\AffiliateService;
use App\Services\Reviews\MarketplaceStats;
use App\Support\MoneyInput;
use App\Support\Nav;
use App\Support\SaleInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->string('tab')->value() ?: 'all';
        $query = Product::with('author', 'category');
        match ($tab) {
            'studio' => $query->where('is_studio_original', true),
            'third_party' => $query->where('is_studio_original', false),
            'draft' => $query->where('status', 'draft'),
            'unpublished' => $query->whereIn('status', ['hidden', 'rejected']),
            default => null,
        };
        $products = $query->latest()->paginate(10)->withQueryString();

        $rows = $products->getCollection()->map(fn ($p) => [
            'title' => $p->title,
            'meta' => ($p->is_studio_original ? 'Studio original' : $p->author->name),
            'b' => $p->priceFormatted(),
            'c' => (string) $p->sales_count,
            'status' => str($p->status)->headline(),
            'tone' => match ($p->status) {
                'live' => 'ok', 'draft', 'scheduled' => 'info', 'changes_requested', 'in_review' => 'wait', 'rejected', 'hidden' => 'bad', default => 'info'
            },
            'primary' => ['label' => 'Edit', 'url' => route('admin.products.edit', $p)],
            'secondary' => $p->status === 'live'
                ? ['label' => 'Hide', 'url' => route('admin.products.hide', $p), 'method' => 'POST']
                : ['label' => 'Publish', 'url' => route('admin.products.publish', $p), 'method' => 'POST'],
        ]);

        return view('dashboard.table', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('products'),
            'crumb' => 'Marketplace', 'title' => 'Products', 'subtitle' => 'Every listing, its pricing, visibility and support state.',
            'stats' => [
                ['k' => 'Live', 'v' => (string) Product::live()->count(), 'tone' => 'ok'],
                ['k' => 'Studio originals', 'v' => (string) Product::where('is_studio_original', true)->count()],
                ['k' => 'Unpublished', 'v' => (string) Product::whereIn('status', ['hidden', 'rejected'])->count()],
                ['k' => 'Avg rating', 'v' => MarketplaceStats::all()['average'] ? number_format(MarketplaceStats::all()['average'], 1) : 'None yet', 'tone' => 'ok'],
            ],
            'tabs' => collect(['all' => 'All', 'studio' => 'Studio originals', 'third_party' => 'Third-party', 'draft' => 'Drafts', 'unpublished' => 'Unpublished'])
                ->map(fn ($label, $key) => ['label' => $label, 'active' => $tab === $key])->values(),
            'colA' => 'Product', 'colB' => 'Price', 'colC' => 'Sales (30d)',
            'rows' => $rows, 'pagination' => $products->links(),
            'actionsHtml' => '<a class="btn btn-dark" href="'.route('admin.products.create').'">New studio product</a>',
        ]);
    }

    public function create(): View
    {
        return view('admin.product-edit', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('products'),
            'product' => new Product, 'categories' => Category::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        MoneyInput::prepare($request, Product::PRICE_FIELDS);
        SaleInput::prepare($request);
        $saleData = $request->validate(SaleInput::rules($request), SaleInput::messages());
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'price_cents' => ['required', 'integer', 'min:0'],
            'extended_price_cents' => ['nullable', 'integer', 'min:0'],
            'support_6m_cents' => ['nullable', 'integer', 'min:0'],
            'support_12m_cents' => ['nullable', 'integer', 'min:0'],
            'installation_fee_cents' => ['nullable', 'integer', 'min:0'],
            'affiliate_pct' => ['nullable', 'integer', 'min:0', 'max:100'],
            'demo_url' => ['nullable', 'url', 'max:255'],
            'documentation_url' => ['nullable', 'url', 'max:255'],
            'demo_credentials' => ['nullable', 'string', 'max:2000'],
            'release_zip' => ['nullable', 'file', 'mimes:zip', 'max:'.(config('uploads.max_zip_mb') * 1024)],
            'banner_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=400,min_height=225,max_width=6000,max_height=6000'],
            'is_featured' => ['sometimes', 'boolean'],
        ]);
        unset($data['release_zip'], $data['banner_image']);
        $data += $saleData;
        $data['is_featured'] = $request->boolean('is_featured');
        $data['affiliate_pct'] ??= (int) config('affiliates.default_pct', 20);

        $product = DB::transaction(function () use ($request, $data): Product {
            $product = Product::create($data + [
                'author_id' => $request->user()->id,
                'slug' => Str::slug($data['title']).'-'.Str::random(5),
                'current_version' => '1.0.0',
                'status' => 'draft',
                'is_studio_original' => true,
            ]);

            $this->storeRelease($request, $product);
            if ($request->hasFile('banner_image')) {
                $product->replaceBanner($request->file('banner_image'));
            }
            AuditLog::record('product.created', $product);

            return $product;
        });

        return redirect()->route('admin.products.edit', $product)
            ->with('status', 'Studio product draft created. Publish it when the release ZIP is ready.');
    }

    public function edit(Product $product): View
    {
        return view('admin.product-edit', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('products'),
            'product' => $product, 'categories' => Category::orderBy('name')->get(),
            'versions' => $product->versions()->latest('id')->get(),
            'paidSalesCount' => MarketplaceStats::paidItems()->where('product_id', $product->id)->count(),
        ]);
    }

    /**
     * Publish a new release of a studio product: the ZIP becomes the download
     * and the changelog is shown on the product page.
     */
    public function storeVersion(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->is_studio_original, 403);

        $data = $request->validate([
            'version' => ['required', 'string', 'max:20', 'regex:/\A\d+\.\d+\.\d+\z/'],
            'type' => ['required', 'in:new,minor,patch'],
            'changelog' => ['nullable', 'string', 'max:20000'],
            'release_zip' => ['required', 'file', 'mimes:zip', 'max:'.(config('uploads.max_zip_mb') * 1024)],
        ]);

        if ($product->versions()->where('version', $data['version'])->exists()
            || ($product->published_at && $data['version'] === $product->current_version)) {
            return back()->withErrors(['version' => 'Enter a new version number; '.$data['version'].' already exists.']);
        }

        DB::transaction(function () use ($request, $product, $data) {
            $product->versions()->create([
                'version' => $data['version'], 'type' => $data['type'], 'changelog' => $data['changelog'] ?? null,
                'status' => 'approved', 'submitted_at' => now(), 'reviewed_at' => now(), 'reviewed_by' => $request->user()->id,
            ]);
            $product->update(['current_version' => $data['version']]);
            $this->storeRelease($request, $product);
            AuditLog::record('product_version.published', $product, ['version' => $data['version']]);
        });

        return back()->with('status', 'Version '.$data['version'].' published.');
    }

    public function updateVersion(Request $request, Product $product, ProductVersion $version): RedirectResponse
    {
        abort_unless($version->product_id === $product->id, 404);

        $data = $request->validate(['changelog' => ['nullable', 'string', 'max:20000']]);
        $version->update($data);
        AuditLog::record('product_version.changelog_updated', $product, ['version' => $version->version]);

        return back()->with('status', 'Changelog for '.$version->version.' saved.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        MoneyInput::prepare($request, Product::PRICE_FIELDS);
        SaleInput::prepare($request);
        $saleData = $request->validate(SaleInput::rules($request), SaleInput::messages());
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'price_cents' => ['required', 'integer', 'min:0'],
            'extended_price_cents' => ['nullable', 'integer', 'min:0'],
            'support_6m_cents' => ['nullable', 'integer', 'min:0'],
            'support_12m_cents' => ['nullable', 'integer', 'min:0'],
            'installation_fee_cents' => ['nullable', 'integer', 'min:0'],
            'affiliate_pct' => ['nullable', 'integer', 'min:0', 'max:'.app(AffiliateService::class)->maxPctFor($product)],
            'demo_url' => ['nullable', 'url', 'max:255'],
            'documentation_url' => ['nullable', 'url', 'max:255'],
            'demo_credentials' => ['nullable', 'string', 'max:2000'],
            'release_zip' => ['nullable', 'file', 'mimes:zip', 'max:'.(config('uploads.max_zip_mb') * 1024)],
            'banner_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=400,min_height=225,max_width=6000,max_height=6000'],
            'status' => ['required', 'in:draft,in_review,changes_requested,rejected,scheduled,live,hidden'],
            'is_featured' => ['sometimes', 'boolean'],
            'highlight_title' => ['nullable', 'string', 'max:120'],
            'highlight_body' => ['nullable', 'string', 'max:600'],
            'direct_sales_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'direct_sales_note' => ['nullable', 'string', 'max:300'],
        ]);
        unset($data['release_zip'], $data['banner_image']);
        $data += $saleData;
        $previousSales = $product->direct_sales_count;
        $salesChanged = ($data['direct_sales_count'] ?? null) !== null && (int) $data['direct_sales_count'] !== $previousSales;
        if (! $salesChanged) {
            unset($data['direct_sales_count'], $data['direct_sales_note']);
        } else {
            $request->validate(['direct_sales_note' => ['required']], ['direct_sales_note.required' => 'Write where these direct sales were made, so the figure can be explained later.']);
            $data['direct_sales_confirmed_at'] = now();
        }
        if (($data['affiliate_pct'] ?? null) === null) {
            unset($data['affiliate_pct']);
        }

        if ($request->hasFile('release_zip') && ! $product->is_studio_original) {
            return back()->withErrors(['release_zip' => 'Private ZIP uploads are only available for studio products.']);
        }

        if ($request->hasFile('banner_image') && ! $product->is_studio_original) {
            return back()->withErrors(['banner_image' => 'Image uploads for third-party products belong to their authors.']);
        }

        if ($product->is_studio_original && $data['status'] === 'live'
            && ! $request->hasFile('release_zip') && ! Storage::disk('local')->exists($product->downloadPath())) {
            return back()->withErrors(['release_zip' => 'Upload the private ZIP before publishing this studio product.']);
        }

        $data['is_featured'] = $request->boolean('is_featured');

        if ($data['status'] === 'live') {
            $data['published_at'] = $product->published_at ?? now();
        }

        $previousBanner = DB::transaction(function () use ($request, $product, $data, $previousSales, $salesChanged): ?string {
            $product->update($data);
            $this->storeRelease($request, $product);
            $previousBanner = $request->hasFile('banner_image')
                ? $product->replaceBanner($request->file('banner_image')) : null;
            AuditLog::record('product.updated', $product);
            if ($salesChanged) {
                AuditLog::record('product.direct_sales_changed', $product, ['from' => $previousSales, 'to' => (int) $data['direct_sales_count'], 'note' => $data['direct_sales_note']]);
                MarketplaceStats::refresh($product);
            }

            return $previousBanner;
        });

        if ($previousBanner) {
            Storage::disk('public')->delete($previousBanner);
        }

        return redirect()->route('admin.products.index')->with('status', 'Product updated.');
    }

    public function publish(Product $product): RedirectResponse
    {
        if ($product->is_studio_original && ! Storage::disk('local')->exists($product->downloadPath())) {
            return back()->withErrors(['release_zip' => 'Upload the private ZIP before publishing this studio product.']);
        }

        $product->update(['status' => 'live', 'published_at' => $product->published_at ?? now()]);
        AuditLog::record('product.published', $product);

        return back()->with('status', $product->title.' is live.');
    }

    public function hide(Product $product): RedirectResponse
    {
        $product->update(['status' => 'hidden']);
        AuditLog::record('product.hidden', $product);

        return back()->with('status', $product->title.' is hidden.');
    }

    private function storeRelease(Request $request, Product $product): void
    {
        if (! $request->hasFile('release_zip')) {
            return;
        }

        $path = $request->file('release_zip')->storeAs(
            'products/'.$product->id, basename($product->downloadPath()), 'local'
        );

        if ($path === false) {
            throw new RuntimeException('Unable to store the private product ZIP.');
        }
    }
}
