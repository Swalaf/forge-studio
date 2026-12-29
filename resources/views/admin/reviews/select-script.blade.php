@push('scripts')
<script>
document.querySelectorAll('[data-select-form]').forEach(function (form) {
    var all = form.querySelector('[data-select-all]');
    if (all) all.addEventListener('change', function () {
        document.querySelectorAll('input[type=checkbox][value]').forEach(function (box) { if (box.form === form && /\[\]$/.test(box.name)) box.checked = all.checked; });
    });
});
</script>
@endpush
