@props(['id', 'name', 'label', 'cents' => null])
<div class="field"><label for="{{ $id }}">{{ $label }} ($)</label><input id="{{ $id }}" type="number" min="0" step="0.01" inputmode="decimal" name="usd[{{ $name }}]" value="{{ old('usd.'.$name, \App\Support\MoneyInput::dollars($cents)) }}" {{ $attributes }}></div>
