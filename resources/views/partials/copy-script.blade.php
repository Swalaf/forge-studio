@once
    @push('scripts')
    <script>
    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var source = button.parentNode.querySelector('[data-copy-source]');
            var done = function () { button.textContent = 'Copied'; setTimeout(function () { button.textContent = 'Copy'; }, 1500); };
            var select = function () {
                var range = document.createRange(); range.selectNodeContents(source);
                var selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range);
                if (document.execCommand('copy')) { done(); }
            };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(source.textContent).then(done, select); } else { select(); }
        });
    });
    </script>
    @endpush
@endonce
