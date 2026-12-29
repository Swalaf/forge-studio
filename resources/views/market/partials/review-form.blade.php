{{-- $action, $review (or null), $product, $name, $country, $stars --}}
@php $formId = 'rf'; $oldScores = old('scores', []); @endphp
<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="review-form" data-review-form>
    @csrf
    <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" class="review-trap">
    <fieldset class="star-pick">
        <legend>Your rating</legend>
        <div class="star-pick-row">
            @foreach ([5 => 'Excellent', 4 => 'Good', 3 => 'Okay', 2 => 'Poor', 1 => 'Bad'] as $value => $word)
                <input type="radio" name="rating" id="{{ $formId }}-s{{ $value }}" value="{{ $value }}" required @checked((int) old('rating', $review?->rating ?? $stars ?? 0) === $value)>
                <label for="{{ $formId }}-s{{ $value }}" title="{{ $word }}"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 1.6l2.6 5.3 5.8.8-4.2 4.1 1 5.8L10 14.9l-5.2 2.7 1-5.8L1.6 7.7l5.8-.8z"/></svg><span class="visually-hidden">{{ $value }} {{ Str::plural('star', $value) }}, {{ $word }}</span></label>
            @endforeach
        </div>
    </fieldset>
    <div class="field"><label for="{{ $formId }}-title">Title <span class="opt">optional</span></label><input id="{{ $formId }}-title" name="title" maxlength="120" value="{{ old('title', $review?->title) }}" placeholder="Sum it up in a few words"></div>
    <div class="field"><label for="{{ $formId }}-body">Your review</label><textarea id="{{ $formId }}-body" name="body" rows="5" required minlength="10" maxlength="3000" placeholder="What did you use it for? What works well, and what could be better?">{{ old('body', $review?->body) }}</textarea></div>
    <details class="review-more" @if ($review && $review->categoryScores()) open @endif>
        <summary>Rate the details <span class="opt">optional</span></summary>
        <div class="score-grid">
            @foreach (\App\Models\Review::CATEGORIES as $key => $label)
                <label for="{{ $formId }}-c-{{ $key }}">{{ $label }}</label>
                <select id="{{ $formId }}-c-{{ $key }}" name="scores[{{ $key }}]"><option value="">No rating</option>@for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}" @selected((int) ($oldScores[$key] ?? $review?->getAttribute('rating_'.$key)) === $i)>{{ $i }} {{ Str::plural('star', $i) }}</option>@endfor</select>
            @endforeach
        </div>
    </details>
    <div class="field-row">
        <div class="field"><label for="{{ $formId }}-name">Name shown to others</label><input id="{{ $formId }}-name" name="display_name" maxlength="60" value="{{ old('display_name', $review?->display_name ?? $name) }}"></div>
        <div class="field"><label for="{{ $formId }}-country">Country <span class="opt">optional</span></label><input id="{{ $formId }}-country" name="country" maxlength="60" value="{{ old('country', $review?->country) }}" autocomplete="country-name"></div>
    </div>
    <div class="field-row">
        <div class="field"><label for="{{ $formId }}-version">Version you use <span class="opt">optional</span></label><input id="{{ $formId }}-version" name="product_version" maxlength="40" value="{{ old('product_version', $review?->product_version ?? $product->current_version) }}"></div>
        <div class="field"><label for="{{ $formId }}-avatar">Your picture <span class="opt">optional</span></label><input id="{{ $formId }}-avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="file-input"></div>
    </div>
    <div class="field"><label for="{{ $formId }}-shots">Screenshots <span class="opt">optional, up to 4</span></label><input id="{{ $formId }}-shots" type="file" name="screenshots[]" multiple accept="image/jpeg,image/png,image/webp" class="file-input"><span class="field-hint">JPG, PNG or WebP, 4 MB each. Hide customer details first, because screenshots are public.</span></div>
    @if ($review && $review->media->isNotEmpty())
        <div class="review-shots">@foreach ($review->media as $shot)<label><img src="{{ $shot->url() }}" alt="Screenshot {{ $loop->iteration }}"><span><input type="checkbox" name="remove_screenshots[]" value="{{ $shot->id }}"> Remove</span></label>@endforeach</div>
    @endif
    <div class="review-form-errors" role="alert" @if (! $errors->any()) hidden @endif>{{ $errors->first() }}</div>
    <div class="review-form-foot">
        <button type="submit" class="btn btn-dark" style="height:46px">{{ $review ? 'Save my review' : 'Send review' }}</button>
        <span class="field-hint">Every review is checked against the same rules, whatever its rating.</span>
    </div>
</form>
