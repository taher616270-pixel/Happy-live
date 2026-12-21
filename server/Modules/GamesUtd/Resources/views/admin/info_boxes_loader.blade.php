<div id="{{ $target }}"><p class="pnl-t-muted" role="status">{{ __('Loading') }}…</p></div>
<template id="{{ $target }}-failed"><x-panel.empty variant="error" :title="__('Failed to load totals')"><x-slot:action><x-panel.button size="sm" icon="fa fa-refresh" data-retry>{{ __('Retry') }}</x-panel.button></x-slot:action></x-panel.empty></template>
<script>
    (function () {
        const box = document.getElementById(@json($target));
        if (!box) return;
        const loading = box.innerHTML;
        const load = () => {
            box.innerHTML = loading;
            fetch(@json($url) + window.location.search, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then((response) => {
                    if (!response.ok) throw new Error(String(response.status));
                    return response.json();
                })
                .then((res) => { box.innerHTML = res.html; })
                .catch(() => { box.innerHTML = document.getElementById(@json($target . '-failed')).innerHTML; });
        };
        box.addEventListener('click', (event) => {
            if (event.target.closest('[data-retry]')) load();
        });
        load();
    })();
</script>
