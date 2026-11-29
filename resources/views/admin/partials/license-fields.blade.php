{{-- Shared licence fields for the issue form and the edit panel on the licence page. --}}
@php
    $limit = old('activation_limit', $license->exists
        ? ($license->max_activations === null ? 'unlimited' : (in_array($license->max_activations, [1, 3, 5], true) ? (string) $license->max_activations : 'custom'))
        : '1');
@endphp

@unless ($license->exists)
    <div class="field">
        <label for="lic-product">Product</label>
        <select id="lic-product" name="product_id" required>
            <option value="">Choose a product</option>
            @foreach ($products as $p)
                <option value="{{ $p->id }}" @selected((string) old('product_id', $license->product_id) === (string) $p->id)>{{ $p->title }}</option>
            @endforeach
        </select>
    </div>
@endunless

<div class="field-row">
    <div class="field">
        <label for="lic-email">Customer email</label>
        <input id="lic-email" type="email" name="customer_email" value="{{ old('customer_email', $license->holderEmail()) }}" placeholder="buyer@example.com">
        <span class="field-hint">Linked to their Forge account automatically if one exists.</span>
    </div>
    <div class="field">
        <label for="lic-name">Purchaser name</label>
        <input id="lic-name" type="text" name="licensee_name" value="{{ old('licensee_name', $license->licensee_name) }}" placeholder="Name or company">
    </div>
</div>

<div class="field-row">
    <div class="field">
        <label for="lic-ref">Purchase reference</label>
        <input id="lic-ref" type="text" name="purchase_reference" value="{{ old('purchase_reference', $license->purchase_reference) }}" placeholder="Invoice, receipt or order number">
    </div>
    <div class="field">
        <label for="lic-type">Licence type</label>
        <select id="lic-type" name="license_type">
            @foreach (['regular' => 'Regular', 'extended' => 'Extended'] as $value => $label)
                <option value="{{ $value }}" @selected(old('license_type', $license->license_type ?? 'regular') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="field-row">
    <div class="field">
        <label for="lic-term">Duration</label>
        <select id="lic-term" name="term">
            @foreach ($terms as $value => $label)
                <option value="{{ $value }}" @selected(old('term', $license->term ?? 'lifetime') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <span class="field-hint">Annual and monthly licences expire one period from issue; renew to extend.</span>
    </div>
    <div class="field">
        <label for="lic-expires">Custom expiry date</label>
        <input id="lic-expires" type="date" name="expires_at" value="{{ old('expires_at', $license->term === 'custom' ? $license->expires_at?->format('Y-m-d') : '') }}">
        <span class="field-hint">Only used when duration is “Custom date”.</span>
    </div>
</div>

<div class="field-row">
    <div class="field">
        <label for="lic-limit">Activation limit</label>
        <select id="lic-limit" name="activation_limit">
            @foreach (['1' => '1 installation', '3' => '3 installations', '5' => '5 installations', 'custom' => 'Custom', 'unlimited' => 'Unlimited'] as $value => $label)
                <option value="{{ $value }}" @selected($limit === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <span class="field-hint">Local and staging hosts (localhost, *.test, *.local) never use a slot.</span>
    </div>
    <div class="field">
        <label for="lic-custom">Custom limit</label>
        <input id="lic-custom" type="number" min="1" name="custom_activations" value="{{ old('custom_activations', $limit === 'custom' ? $license->max_activations : '') }}">
    </div>
</div>

<div class="field-row">
    <div class="field">
        <label for="lic-grace">Offline grace period (days)</label>
        <input id="lic-grace" type="number" min="0" max="90" name="grace_days" value="{{ old('grace_days', $license->grace_days) }}" required>
        <span class="field-hint">How long an installation keeps working if it cannot reach the licence server.</span>
    </div>
    <div class="field">
        <label for="lic-support">Support until</label>
        <input id="lic-support" type="date" name="support_until" value="{{ old('support_until', ($license->support_until ?? now()->addYear())->format('Y-m-d')) }}">
    </div>
</div>

<label style="display:flex;gap:10px;align-items:center;font-size:13.5px">
    <input type="hidden" name="updates_access" value="0">
    <input type="checkbox" name="updates_access" value="1" @checked(old('updates_access', $license->updates_access ?? true))>
    Include access to updates
</label>
<label style="display:flex;gap:10px;align-items:center;font-size:13.5px">
    <input type="hidden" name="allow_reactivation" value="0">
    <input type="checkbox" name="allow_reactivation" value="1" @checked(old('allow_reactivation', $license->allow_reactivation ?? true))>
    Let the buyer deactivate an installation themselves to move to a new domain
</label>

<div class="field">
    <label for="lic-notes">Internal notes</label>
    <textarea id="lic-notes" name="notes" rows="3" placeholder="Visible to admins only">{{ old('notes', $license->notes) }}</textarea>
</div>
