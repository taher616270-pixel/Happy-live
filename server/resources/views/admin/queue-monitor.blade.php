{{-- Queue Monitor (admin/queue-monitor, the platform administrator only): the first 50 pending and 20 failed jobs, refreshed every 15 seconds
     from admin/queue-monitor/status. A panel screen on the kit (stat tiles, tables, badges, alert, empty state); it renders what the feed
     returns and has no control that retries, deletes or flushes anything. --}}
<div id="qm-error-box" hidden><x-panel.alert id="qm-error" icon="fa fa-exclamation-triangle"></x-panel.alert></div>

<x-panel.stat-grid>
    <x-panel.stat-card :label="__('Pending Jobs')" value="-" value-id="qm-pending-count" icon="fa fa-clock-o" tone="accent" />
    <x-panel.stat-card :label="__('Failed Jobs')" value="-" value-id="qm-failed-count" icon="fa fa-exclamation-triangle" tone="danger" />
</x-panel.stat-grid>

<x-panel.table :title="__('Pending Jobs')" mobile="stack">
    <table class="pnl-table">
        <thead><tr>
            <th>{{ __('ID') }}</th><th>{{ __('Queue') }}</th><th>{{ __('Job') }}</th><th>{{ __('Attempts') }}</th><th>{{ __('Created At') }}</th>
        </tr></thead>
        <tbody id="qm-pending-rows"></tbody>
    </table>
    <div id="qm-pending-empty" hidden><x-panel.empty :title="__('Nothing here')" /></div>
</x-panel.table>

<x-panel.table :title="__('Failed Jobs')" mobile="stack">
    <table class="pnl-table">
        <thead><tr>
            <th>{{ __('ID') }}</th><th>{{ __('Queue') }}</th><th>{{ __('Job') }}</th><th>{{ __('Error') }}</th><th>{{ __('Failed At') }}</th>
        </tr></thead>
        <tbody id="qm-failed-rows"></tbody>
    </table>
    <div id="qm-failed-empty" hidden><x-panel.empty :title="__('Nothing here')" /></div>
</x-panel.table>

@php
    $qmLabels = ['id' => __('ID'), 'queue' => __('Queue'), 'job' => __('Job'), 'attempts' => __('Attempts'), 'created' => __('Created At'), 'error' => __('Error'), 'failed' => __('Failed At'), 'loadFailed' => __('Something went wrong')];
@endphp
<script>
    (function () {
        var STATUS_URL = @json(url('admin/queue-monitor/status'));
        var LABELS = {!! json_encode($qmLabels, JSON_HEX_TAG | JSON_HEX_AMP) !!};

        function cell(label, child) {
            var td = document.createElement('td');
            td.setAttribute('data-label', label);
            td.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
            return td;
        }

        function text(value) { return (value === null || value === undefined) ? '-' : String(value); }

        function badge(value, tone) {
            var span = document.createElement('span');
            span.className = 'pnl-badge pnl-badge--' + tone;
            span.textContent = text(value);
            return span;
        }

        function code(value) {
            var el = document.createElement('code');
            el.className = 'pnl-code';
            el.textContent = text(value);
            return el;
        }

        function fill(tbody, emptyEl, rows, build) {
            tbody.textContent = '';
            emptyEl.hidden = rows.length > 0;
            rows.forEach(function (row) {
                var tr = document.createElement('tr');
                build(row).forEach(function (td) { tr.appendChild(td); });
                tbody.appendChild(tr);
            });
        }

        function render(data) {
            document.getElementById('qm-pending-count').textContent = data.pending_count;
            document.getElementById('qm-failed-count').textContent = data.failed_count;

            fill(document.getElementById('qm-pending-rows'), document.getElementById('qm-pending-empty'), data.pending_jobs || [],
                function (job) {
                    return [cell(LABELS.id, text(job.id)), cell(LABELS.queue, badge(job.queue, 'neutral')), cell(LABELS.job, code(job.job_class)),
                        cell(LABELS.attempts, badge(job.attempts, Number(job.attempts) > 0 ? 'warning' : 'neutral')), cell(LABELS.created, text(job.created_at))];
                });

            fill(document.getElementById('qm-failed-rows'), document.getElementById('qm-failed-empty'), data.failed_jobs || [],
                function (job) {
                    return [cell(LABELS.id, text(job.id)), cell(LABELS.queue, badge(job.queue, 'neutral')), cell(LABELS.job, code(job.job_class)),
                        cell(LABELS.error, code(job.exception)), cell(LABELS.failed, text(job.failed_at))];
                });
        }

        function fail(message) {
            document.getElementById('qm-error').querySelector('span').textContent = message;
            document.getElementById('qm-error-box').hidden = false;
        }

        function load() {
            fetch(STATUS_URL, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (response) { return response.json(); })
                .then(function (payload) {
                    if (payload.status !== 'success') {
                        fail(payload.message || LABELS.loadFailed);
                        return;
                    }
                    document.getElementById('qm-error-box').hidden = true;
                    render(payload.data);
                })
                .catch(function () { fail(LABELS.loadFailed); });
        }

        load();
        var timer = setInterval(load, 15000);

        // The poll must not outlive the page: stop on unload and on the next pjax navigation.
        function stop() { clearInterval(timer); }
        window.addEventListener('pagehide', stop);
        if (window.jQuery) { window.jQuery(document).one('pjax:start', stop); }
    })();
</script>
