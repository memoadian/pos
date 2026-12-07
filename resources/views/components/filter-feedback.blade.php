<div data-filter-feedback class="space-y-2 text-sm">
    <p data-filter-loading role="status" class="text-slate-600" hidden>Actualizando resultados…</p>
    <div data-filter-error class="flex flex-wrap items-center gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-red-800" hidden>
        <p role="alert">No se pudieron actualizar los resultados. Se muestran los resultados anteriores.</p>
        <button type="button" data-filter-retry class="min-h-11 rounded-md px-3 font-semibold underline underline-offset-2">Reintentar</button>
    </div>
</div>

@once
<script>
    function createTableFilter(results, retry, { format = 'json', remember = true } = {}) {
        const feedback = document.querySelector('[data-filter-feedback]');
        const loading = feedback.querySelector('[data-filter-loading]');
        const error = feedback.querySelector('[data-filter-error]');
        const retryButton = feedback.querySelector('[data-filter-retry]');
        let request;
        retryButton.addEventListener('click', retry);

        return async function loadResults(url, updateResults) {
            request?.abort();
            const controller = new AbortController();
            request = controller;
            const returnFocus = document.activeElement === retryButton;
            const timeout = setTimeout(() => controller.abort(), 15000);
            results.setAttribute('aria-busy', 'true');
            error.hidden = true;
            loading.hidden = false;
            if (returnFocus) {
                results.tabIndex = -1;
                results.focus({ preventScroll: true });
            }

            try {
                const response = await fetch(url, {
                    signal: controller.signal,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: format === 'json' ? 'application/json' : 'text/html' },
                });
                if (!response.ok || response.redirected) throw new Error(`HTTP ${response.status}`);
                const data = format === 'json' ? await response.json() : await response.text();
                if (request !== controller) return;
                updateResults(data);
                if (remember) history.replaceState(null, '', url.pathname + url.search);
            } catch {
                if (request === controller) error.hidden = false;
            } finally {
                clearTimeout(timeout);
                if (request === controller) {
                    loading.hidden = true;
                    results.removeAttribute('aria-busy');
                    request = null;
                }
            }
        };
    }
</script>
@endonce
