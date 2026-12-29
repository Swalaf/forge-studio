@extends('layouts.dashboard')
@section('title', $product->exists ? 'Edit — '.$product->title : 'New studio product')
@section('content')
<x-page-head eyebrow="Marketplace" :title="$product->exists ? $product->title : 'New studio product'" :subtitle="$product->exists ? 'Shape your listing, manage its storefront and control visibility.' : 'Build a Studio original with a clear preview, pricing and a private release.'" />

<div class="listing-workspace">
<x-licensing-details :product="$product" />
<form method="POST" action="{{ $product->exists ? route('admin.products.update', $product) : route('admin.products.store') }}" enctype="multipart/form-data" class="card listing-form">
    @csrf
    @if ($product->exists) @method('PUT') @endif
    <div class="listing-section-head">
        <div><div class="eyebrow eyebrow-accent">01 / Listing details</div><h2>{{ $product->exists ? 'Edit this product' : 'Introduce your product' }}</h2><p>Help buyers understand what this software does and why it matters.</p></div>
        @if ($product->exists)
            <x-pill :tone="match ($product->status) { 'live' => 'ok', 'in_review', 'changes_requested' => 'wait', default => 'info' }">{{ str($product->status)->headline() }}</x-pill>
        @else
            <x-pill tone="info">Studio original</x-pill>
        @endif
    </div>
    <div class="field"><label for="studio-title">Title</label><input id="studio-title" type="text" name="title" value="{{ old('title', $product->title) }}" placeholder="e.g. Atlas UI Kit" required></div>
    <div class="field"><label for="studio-tagline">Tagline</label><input id="studio-tagline" type="text" name="tagline" value="{{ old('tagline', $product->tagline) }}" placeholder="A short, compelling summary"></div>
    <div class="field"><label for="studio-description">Description</label><textarea id="studio-description" name="description" rows="6" placeholder="What does it do, and who is it for?">{{ old('description', $product->description) }}</textarea></div>
    <div class="field-row">
        <div class="field">
            <label for="studio-category">Category</label>
            <select id="studio-category" name="category_id">
                <option value="">Choose a category</option>
                @foreach ($categories as $c)
                    <option value="{{ $c->id }}" @selected((string) old('category_id', $product->category_id) === (string) $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field"><label for="studio-demo">Demo URL</label><input id="studio-demo" type="url" name="demo_url" value="{{ old('demo_url', $product->demo_url) }}" placeholder="https://"></div>
    </div>
    <div class="field"><label for="studio-docs">Documentation URL</label><input id="studio-docs" type="url" name="documentation_url" value="{{ old('documentation_url', $product->documentation_url) }}" placeholder="https://docs.example.com"><span class="field-hint">Installation guide or user manual. Shown as a button on the product page.</span></div>
    <div class="field"><label for="studio-highlight-title">Highlight title</label><input id="studio-highlight-title" name="highlight_title" maxlength="120" value="{{ old('highlight_title', $product->highlight_title) }}" placeholder="What makes this script worth buying, in a few words"></div>
    <div class="field"><label for="studio-highlight-body">Highlight text</label><textarea id="studio-highlight-body" name="highlight_body" rows="3" maxlength="600">{{ old('highlight_body', $product->highlight_body) }}</textarea><span class="field-hint">Shown at the top of the product page. Only claim what the script really does.</span></div>
    <div class="field">
        <label for="studio-demo-login">Demo login details</label>
        <textarea id="studio-demo-login" name="demo_credentials" rows="4" placeholder="Admin: admin@demo.com / demo123&#10;User: user@demo.com / demo123">{{ old('demo_credentials', $product->demo_credentials) }}</textarea>
        <span class="field-hint">Shown publicly on the product page next to the live demo, so buyers can log in and test. Use demo-only accounts, never real passwords.</span>
    </div>

    @if (! $product->exists || $product->is_studio_original)
        <x-product-banner-field :product="$product" />
    @endif

    <div class="listing-divider"></div>
    <div class="listing-section-head"><div><div class="eyebrow eyebrow-accent">{{ $product->exists && ! $product->is_studio_original ? '02' : '03' }} / Pricing</div><h2>Set your price</h2><p>Enter amounts in USD cents. For example, 2900 means $29.00.</p></div></div>
    <div class="field-row">
        <div class="field"><label for="studio-price">Regular price (cents)</label><input id="studio-price" type="number" min="0" name="price_cents" value="{{ old('price_cents', $product->price_cents) }}" required></div>
        <div class="field"><label for="studio-extended">Extended price (cents)</label><input id="studio-extended" type="number" min="0" name="extended_price_cents" value="{{ old('extended_price_cents', $product->extended_price_cents) }}" placeholder="Optional"></div>
    </div>
    <x-sale-fields :product="$product" />
    @if ($product->exists)
    <div class="field">
        <label for="studio-direct-sales">Direct sales outside this site</label>
        <div style="display:flex;gap:10px;flex-wrap:wrap"><input id="studio-direct-sales" type="number" min="0" name="direct_sales_count" value="{{ old('direct_sales_count', $product->direct_sales_count) }}" style="max-width:150px"><input name="direct_sales_note" maxlength="300" aria-label="Where these sales were made" placeholder="Where they were made, such as WhatsApp in 2023" value="{{ old('direct_sales_note', $product->direct_sales_note) }}" style="flex:1 1 220px"></div>
        <span class="field-hint">Only real sales, such as direct or WhatsApp sales. Buyers see these plus the <strong>{{ number_format($paidSalesCount) }}</strong> paid {{ Str::plural('order', $paidSalesCount) }} made here: {{ number_format($product->sales_count) }} now. Paid orders count by themselves, so leave them out. Changes are recorded in the audit log.</span>
    </div>
    @endif
    <div class="field-row">
        <div class="field"><label for="studio-support6">6 months support (cents)</label><input id="studio-support6" type="number" min="0" name="support_6m_cents" value="{{ old('support_6m_cents', $product->support_6m_cents) }}" placeholder="Optional, e.g. 1500"></div>
        <div class="field"><label for="studio-support12">12 months support (cents)</label><input id="studio-support12" type="number" min="0" name="support_12m_cents" value="{{ old('support_12m_cents', $product->support_12m_cents) }}" placeholder="Optional, e.g. 2500"></div>
        <div class="field"><label for="studio-install">Installation fee (cents)</label><input id="studio-install" type="number" min="0" name="installation_fee_cents" value="{{ old('installation_fee_cents', $product->installation_fee_cents) }}" placeholder="Optional, e.g. 2000"></div>
    </div>
    <span class="field-hint" style="margin-top:-8px">Every purchase includes {{ config('support.free_months', 1) }} month of free support. Buyers can add a support package or installation at checkout and renew support later. Leave a field empty to not offer it.</span>
    <div class="field-row">
        <div class="field">
            <label for="studio-affiliate">Affiliate commission (%)</label>
            <input id="studio-affiliate" type="number" min="0" max="{{ app(\App\Services\Affiliates\AffiliateService::class)->maxPctFor($product) }}" name="affiliate_pct" value="{{ old('affiliate_pct', $product->affiliate_pct ?? config('affiliates.default_pct', 20)) }}">
            <span class="field-hint">Paid from the {{ $product->is_studio_original || ! $product->exists ? 'studio' : 'author' }}'s share. 0 turns affiliates off. Changes only apply to future sales.</span>
        </div>
    </div>

    @if (! $product->exists || $product->is_studio_original)
        <div class="listing-divider"></div>
        <div class="listing-section-head"><div><div class="eyebrow eyebrow-accent">04 / Release file</div><h2>Attach the build</h2><p>The private ZIP must exist before this product can go live.</p></div></div>
        <div class="listing-upload"><div class="listing-upload-icon" aria-hidden="true">ZIP</div><div class="field"><label for="studio-release">Private release ZIP (max {{ config('uploads.max_zip_mb') }} MB)</label><input id="studio-release" type="file" name="release_zip" accept=".zip,application/zip"><span class="field-hint">{{ $product->exists ? 'Current version: '.$product->current_version.'. Leave empty to keep the existing file.' : 'Initial version: 1.0.0. You can also upload after creating the draft.' }} Never place paid software in public storage.</span></div></div>
    @endif

    <div class="listing-divider"></div>
    <div class="listing-section-head"><div><div class="eyebrow eyebrow-accent">{{ $product->exists && ! $product->is_studio_original ? '03' : '05' }} / Visibility</div><h2>Choose when it appears</h2><p>Drafts stay off the storefront until you publish them.</p></div></div>
    @if ($product->exists)
        <div class="field"><label for="studio-status">Product status</label><select id="studio-status" name="status">
            @foreach (['draft','in_review','changes_requested','rejected','scheduled','live','hidden'] as $s)
                <option value="{{ $s }}" @selected(old('status', $product->status) === $s)>{{ str($s)->headline() }}</option>
            @endforeach
        </select></div>
    @endif
    <label class="listing-feature-toggle">
        <span><strong>Feature on homepage</strong><small>Highlight this product in the storefront's featured selection when live.</small></span>
        <input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $product->is_featured))>
    </label>
    <div class="listing-actions"><button type="submit" class="btn btn-dark">{{ $product->exists ? 'Save changes' : 'Create draft' }}</button><a href="{{ route('admin.products.index') }}" class="btn btn-ghost">Back to products</a></div>
</form>

@if ($product->exists)
    <div class="card listing-form">
        <div class="listing-section-head"><div><div class="eyebrow eyebrow-accent">Releases</div><h2>Versions &amp; changelog</h2><p>Current version: <strong>{{ $product->current_version ?: '—' }}</strong>. Approved changelogs are shown on the product page.</p></div></div>

        @if ($product->is_studio_original)
            <form method="POST" action="{{ route('admin.products.versions.store', $product) }}" enctype="multipart/form-data" style="display:grid;gap:12px">
                @csrf
                <div class="field-row">
                    <div class="field"><label for="new-version">New version</label><input id="new-version" type="text" name="version" value="{{ old('version') }}" placeholder="1.1.0" required></div>
                    <div class="field"><label for="new-version-type">Type</label><select id="new-version-type" name="type"><option value="minor" @selected(old('type') === 'minor')>Minor update</option><option value="patch" @selected(old('type') === 'patch')>Patch / fix</option><option value="new" @selected(old('type') === 'new')>New product</option></select></div>
                </div>
                <div class="field"><label for="new-version-changelog">Changelog</label><textarea id="new-version-changelog" name="changelog" rows="4" placeholder="What changed in this release?">{{ old('changelog') }}</textarea></div>
                <div class="field"><label for="new-version-zip">Release ZIP (max {{ config('uploads.max_zip_mb') }} MB)</label><input id="new-version-zip" type="file" name="release_zip" accept=".zip,application/zip" required></div>
                <div class="listing-actions"><button type="submit" class="btn btn-dark">Publish version</button></div>
            </form>
            <div class="listing-divider"></div>
        @endif

        @forelse ($versions as $v)
            <form method="POST" action="{{ route('admin.products.versions.update', [$product, $v]) }}" style="display:grid;gap:8px;padding:12px 0;border-bottom:1px solid var(--border-soft)">
                @csrf @method('PUT')
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
                    <strong>v{{ $v->version }} <span style="font-weight:400;color:var(--muted);font-size:13px">· {{ str($v->type)->headline() }} · {{ ($v->reviewed_at ?? $v->submitted_at ?? $v->created_at)->format('d M Y') }}</span></strong>
                    <x-pill :tone="match ($v->status) { 'approved' => 'ok', 'pending' => 'wait', 'rejected' => 'bad', default => 'info' }">{{ str($v->status)->headline() }}</x-pill>
                </div>
                <div class="field"><label for="changelog-{{ $v->id }}">Changelog</label><textarea id="changelog-{{ $v->id }}" name="changelog" rows="3" placeholder="No changelog yet">{{ $v->changelog }}</textarea></div>
                <button type="submit" class="btn btn-outline btn-sm" style="justify-self:start">Save changelog</button>
            </form>
        @empty
            <p style="color:var(--muted);margin:0">No versions recorded yet.@if ($product->is_studio_original) Publish one above to add a changelog.@endif</p>
        @endforelse
    </div>
@endif
</div>
@endsection
