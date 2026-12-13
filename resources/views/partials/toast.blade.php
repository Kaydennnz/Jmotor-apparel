@if (session('status'))
    <div id="ui-toast" class="ui-toast" role="status" aria-live="polite">
        <span class="ui-toast-dot" aria-hidden="true"></span>
        <span>{{ session('status') }}</span>
        <button type="button" class="ui-toast-close" id="ui-toast-close" aria-label="Dismiss notification">×</button>
    </div>
    <script>
    (function () {
        const toast = document.getElementById('ui-toast');
        const closeBtn = document.getElementById('ui-toast-close');
        if (!toast) return;
        function dismiss() {
            toast.classList.add('is-hiding');
            setTimeout(() => toast.remove(), 220);
        }
        const timer = setTimeout(dismiss, 4200);
        if (closeBtn) {
            closeBtn.addEventListener('click', () => {
                clearTimeout(timer);
                dismiss();
            });
        }
    })();
    </script>
@endif
