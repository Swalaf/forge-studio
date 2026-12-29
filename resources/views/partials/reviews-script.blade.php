@once
@push('scripts')
<script src="{{ asset('js/reviews.js') }}?v={{ @filemtime(public_path('js/reviews.js')) }}" data-token="{{ csrf_token() }}" defer></script>
@endpush
@endonce
