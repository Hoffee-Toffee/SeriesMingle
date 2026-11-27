<div id="loading" class="loaded" aria-hidden="true">
    <div class="lds-ripple">
        <div></div>
        <div></div>
    </div>
</div>
<script>
    (() => {
        const overlay = document.getElementById('loading');
        if (!overlay) return;

        let showTimer = null;
        let pendingMessages = 0;

        const show = (delay) => {
            clearTimeout(showTimer);
            showTimer = setTimeout(() => overlay.classList.replace('loaded', 'loading'), delay);
        };
        const hide = () => {
            clearTimeout(showTimer);
            overlay.classList.replace('loading', 'loaded');
        };

        // Full page navigations: same-origin links and form submissions.
        document.addEventListener('click', (event) => {
            const link = event.target.closest('a[href]');
            if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;
            if (link.target === '_blank' || link.hasAttribute('download')) return;
            const url = new URL(link.href, location.href);
            if (url.origin !== location.origin || (url.pathname === location.pathname && url.search === location.search)) return;
            show(400);
        });
        document.addEventListener('submit', (event) => {
            if (!event.defaultPrevented) show(400);
        });
        window.addEventListener('pageshow', hide);

        // Slow Livewire round trips (media lookups, refetches, schedule regeneration).
        document.addEventListener('livewire:init', () => {
            window.Livewire.interceptMessage(({ onFinish, onCancel, onSkipped }) => {
                let finished = false;
                const done = () => {
                    if (finished) return;
                    finished = true;
                    pendingMessages = Math.max(0, pendingMessages - 1);
                    if (pendingMessages === 0) hide();
                };

                pendingMessages++;
                show(600);
                onFinish(done);
                onCancel(done);
                onSkipped(done);
            });
        });
    })();
</script>
