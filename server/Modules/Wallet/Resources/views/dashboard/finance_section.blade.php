{{-- The finance section of the dashboard (kit): the filter, the figures, the revenue chart, the latest withdrawals and payments, the top users and the core
     wallet's transactions. The figures, tables and chart are filled by the script below from the dashboard endpoints under $statsBase. --}}
@php
    // the cards of the row above the charts: the wallet's own and any a feature adds with PanelSlots 'finance.stat'
    // (id, label, icon, uri = a dashboard.card endpoint under the page's base, key = the field of its answer, unit? = 'money' (default, "n $") or 'count' (a bare number), order?, visible?)
    $financeStats = collect(\App\Admin\Support\PanelSlots::all('finance.stat'))
        ->filter(fn ($stat) => ! isset($stat['visible']) || ($stat['visible'])())
        ->sortBy(fn ($stat) => $stat['order'] ?? 100)
        ->all();
@endphp

<x-panel.toolbar>
    <x-panel.button id="toggleFilter" size="icon" icon="fas fa-filter">{{ __('Filter') }}</x-panel.button>
</x-panel.toolbar>

<x-panel.card id="filterCard" hidden>
    <div class="pnl-fgrid">
        <x-panel.field :label="__('From')" for="from_date"><input type="date" id="from_date" class="pnl-input"></x-panel.field>
        <x-panel.field :label="__('To')" for="to_date"><input type="date" id="to_date" class="pnl-input"></x-panel.field>
    </div>
    <x-slot:foot>
        <x-panel.button id="applyFilter" variant="primary">{{ __('Filter') }}</x-panel.button>
    </x-slot:foot>
</x-panel.card>

<x-panel.stat-grid>
    @foreach ($financeStats as $id => $stat)
        <x-panel.stat-card :id="$id" :label="__($stat['label'] ?? $id)" :value="($stat['unit'] ?? 'money') === 'count' ? '0' : '0 $'" value-class="amount" :icon="'fa-solid ' . ($stat['icon'] ?? 'fa-coins')" />
    @endforeach
</x-panel.stat-grid>

<div class="pnl-grid pnl-grid--home">
    <div class="pnl-stack-lg">
        <x-panel.chart-card :title="__('shipments_revenue')" canvas="shipmentsChart" height="lg">
            <x-slot:header>
                <div class="pnl-selectwrap">
                    <select id="filterChart" class="pnl-select pnl-select--fit">
                        <option value="7" selected>{{ __("filter_week") }}</option>
                        <option value="30">{{ __("filter_month") }}</option>
                        <option value="365">{{ __("filter_year") }}</option>
                    </select>
                </div>
            </x-slot:header>
        </x-panel.chart-card>

        <x-panel.table :title="__('latest_withdrawals')" mobile="scroll">
            <table class="pnl-table">
                <thead><tr>
                    <th scope="col">{{ __("table_header_index") }}</th>
                    <th scope="col">{{ __("table_header_account") }}</th>
                    <th scope="col">{{ __("table_header_amount") }}</th>
                    <th scope="col">{{ __("table_header_date") }}</th>
                </tr></thead>
                <tbody id="withdrawalsTable"></tbody>
            </table>
        </x-panel.table>
    </div>

    <div class="pnl-stack-lg">
        <x-panel.table :title="__('latest_payments')" mobile="scroll">
            <table class="pnl-table">
                <thead><tr>
                    <th scope="col">{{ __("table_header_index") }}</th>
                    <th scope="col">{{ __("table_header_gateway") }}</th>
                    <th scope="col">{{ __("table_header_amount") }}</th>
                    <th scope="col">{{ __("table_header_status") }}</th>
                    <th scope="col">{{ __("table_header_date") }}</th>
                </tr></thead>
                <tbody id="paymentsTable"></tbody>
            </table>
        </x-panel.table>

        <x-panel.card :title="__('top_users_shipping')">
            <div class="pnl-peoplegrid" id="topUsersContainer"></div>
        </x-panel.card>
    </div>
</div>

<x-panel.table :title="__('Core Wallet Transactions')" mobile="scroll">
    <table id="walletLogsTable" class="pnl-table">
        <thead><tr>
            <th scope="col">{{ __('ID') }}</th>
            <th scope="col">{{ __('User') }}</th>
            <th scope="col">{{ __('Amount') }}</th>
            <th scope="col">{{ __('balance before') }}</th>
            <th scope="col">{{ __('amount after') }}</th>
            <th scope="col">{{ __('created at') }}</th>
        </tr></thead>
        <tbody></tbody>
    </table>
</x-panel.table>

<script>
(function () {
    var routePrefix = "{{ $statsBase }}";
    var portalPrefix = "{{ explode('/', $statsBase)[0] }}";
    // Stored values (names, messages) are data, not markup.
    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

function loadWalletLogs() {
    var tbody = document.querySelector('#walletLogsTable tbody');
    if (!tbody) { return; }
    fetch('/' + routePrefix + '/dashboard/wallet-logs/ajax', {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    }).then(function (response) {
        if (!response.ok) { throw response; }
        return response.json();
    }).then(function (response) {
        var html = '';
        if (response.data && response.data.length > 0) {
            response.data.forEach(function (log) {
                var amount = parseFloat(log.amount);
                var tone = amount > 0 ? 'success' : (amount < 0 ? 'danger' : 'neutral');
                html += '<tr>'
                    + '<td>' + escapeHtml(log.id) + '</td>'
                    + '<td class="cell-user">'
                    + '<a href="/' + portalPrefix + '/users/' + escapeHtml(log.user_id) + '" class="pnl-ucell">'
                    + '<span class="pnl-av"><img src="' + escapeHtml(log.img) + '" alt=""></span>'
                    + '<span><bdi class="pnl-ucell__name">' + escapeHtml(log.user_name) + '</bdi>'
                    + '<span class="pnl-ucell__ids"><span>' + escapeHtml(log.user_uid) + '</span></span></span>'
                    + '</a></td>'
                    + '<td><span class="pnl-badge pnl-badge--' + tone + '"><bdi dir="ltr">' + amount.toLocaleString() + ' $</bdi></span></td>'
                    + '<td>' + escapeHtml(log.before_amount) + '</td>'
                    + '<td>' + escapeHtml(log.after_amount) + '</td>'
                    + '<td>' + escapeHtml(log.created_at) + '</td>'
                    + '</tr>';
            });
        } else {
            html = '<tr><td colspan="6" class="pnl-text-center">' + @json(__('No records')) + '</td></tr>';
        }
        tbody.innerHTML = html;
    }).catch(function (error) {
        console.error('wallet logs failed', error);
    });
}

loadWalletLogs();
    // Functions other widgets and the tab loader call by name stay global; everything
    // else is private, so a second pjax visit re-declares nothing.
    window.escapeHtml = escapeHtml;
    window.loadWalletLogs = loadWalletLogs;
    // the overview's loader runs what features register here (the base names none of the wallet's functions)
    (window.dashboardOverviewInit = window.dashboardOverviewInit || []).push(loadWalletLogs);
})();
</script>




@include('admin.partials.chartjs')

<script>
(function () {
    var routePrefix = "{{ $statsBase }}";
    var portalPrefix = "{{ explode('/', $statsBase)[0] }}";
var completed = "{{ __('completed') }}";
var cancelled = "{{ __('cancelled') }}";

var shipmentsChart = null;

function getFilters() {
    return {
        from: document.getElementById('from_date')?.value || '',
        to: document.getElementById('to_date')?.value || '',
        days: document.getElementById('filterChart')?.value || 7
    };
}

function animateAmount(el, value, unit) {
    let start = 0;
    const duration = 100;
    const startTime = performance.now();
    function step(now) {
        const p = Math.min((now - startTime)/duration, 1);
        el.innerText = Math.floor(start + p*value).toLocaleString() + (unit === 'count' ? '' : ' $');
        if (p<1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
}

function renderStatusBadge(status) {
    return status == 1
        ? `<span class="pnl-badge pnl-badge--success">${completed}</span>`
        : `<span class="pnl-badge pnl-badge--danger">${cancelled}</span>`;
}

/* =======================
   Cards Loader
======================= */
var financeStats = @json(collect($financeStats)->map(fn ($stat) => ['uri' => $stat['uri'], 'key' => $stat['key'] ?? null, 'unit' => ($stat['unit'] ?? 'money') === 'count' ? 'count' : 'money'])->all());

async function loadFinanceCards() {
    try {
        const { from, to } = getFilters();
        // one request per endpoint: several cards may read fields of the same answer
        const answers = {};
        await Promise.all(Object.values(financeStats).map(async stat => {
            if (answers[stat.uri]) return;
            answers[stat.uri] = fetch(`/${routePrefix}/${stat.uri}?from=${from}&to=${to}`).then(res => {
                if (!res.ok) throw new Error(res.statusText);
                return res.json();
            }).catch(err => { console.error('Cards load error:', err); return {}; });
            await answers[stat.uri];
        }));
        for (const id of Object.keys(financeStats)) {
            const stat = financeStats[id];
            const data = await answers[stat.uri];
            const card = document.getElementById(id);
            const value = data[stat.key || id];
            if (card && value !== undefined) animateAmount(card.querySelector('.amount'), value, stat.unit);
        }
    } catch(err) {
        console.error('Cards load error:', err);
    }
}

/* =======================
   Tables Loader
======================= */
async function loadFinanceTables() {
    const paymentsTbody = document.getElementById('paymentsTable');
    const withdrawalsTbody = document.getElementById('withdrawalsTable');
    const topUsersContainer = document.getElementById('topUsersContainer');

    try {
        const res = await fetch(`/${routePrefix}/dashboard/finance/tables`);
        console.log('Finance tables API status:', res.status);
       const defaultAvatar = "{{ asset('images/businessman-icon.jpg') }}";

        if (!res.ok) throw new Error(`HTTP ${res.status}: ${res.statusText}`);

        const data = await res.json();
        console.log('Finance tables data:', data);

        paymentsTbody.innerHTML = '';
        (data.payments || []).forEach(p => {
            paymentsTbody.innerHTML += `
                <tr>
                    <td>#${escapeHtml(p.id)}</td>
                    <td>${escapeHtml(p.gateway)}</td>
                    <td>${p.amount.toLocaleString()} $</td>
                    <td>${renderStatusBadge(p.status)}</td>
                    <td class="pnl-hint">${escapeHtml(p.date)}</td>
                </tr>
            `;
        });

        withdrawalsTbody.innerHTML = '';
        (data.withdrawals || []).forEach(w => {
            withdrawalsTbody.innerHTML += `
                <tr>
                    <td>#${escapeHtml(w.id)}</td>
                    <td class="cell-user">
                        <a href="/${portalPrefix}/users/${escapeHtml(w.user_id)}" target="_blank" rel="noopener" class="pnl-ucell">
                            <span class="pnl-av"><img src="${escapeHtml(w.img || '/images/default-avatar.png')}" alt=""></span>
                            <span>
                                <bdi class="pnl-ucell__name">${escapeHtml(w.user_name)}</bdi>
                                <span class="pnl-ucell__ids"><span>${escapeHtml(w.uid || '')}</span></span>
                            </span>
                        </a>
                    </td>
                    <td>${w.amount.toLocaleString()} $</td>
                    <td class="pnl-hint">${escapeHtml(w.date)}</td>
                </tr>
            `;
        });

        // عرض المستخدمين الأعلى
        let topUsers = data.topUsers ?? [];
        if (!Array.isArray(topUsers) || topUsers.length === 0) {
            console.warn('No top users found, displaying defaults.');
            topUsers = [
                { name: "User 1", avatar: defaultAvatar },
                { name: "User 2", avatar: defaultAvatar },
                { name: "User 3", avatar: defaultAvatar },
                { name: "User 4", avatar: defaultAvatar },
                { name: "User 5", avatar: defaultAvatar }
            ];
        }

        topUsersContainer.innerHTML = topUsers.map(u => `
            <a class="pnl-person" href="/${portalPrefix}/users/${escapeHtml(u.id)}">
                <span class="pnl-av pnl-av--lg"><img src="${escapeHtml(u.avatar)}" alt="" onerror="this.onerror=null; this.src='/images/default-avatar.png'"></span>
                <strong>${escapeHtml(u.name)}</strong>
                <span class="pnl-hint">${escapeHtml(u.uid)}</span>
            </a>
        `).join('');

    } catch(err) {
        console.error('Finance tables load error:', err);

        paymentsTbody.innerHTML = `<tr><td colspan="5" class="pnl-text-center">{{ __('No Data') }}</td></tr>`;
        withdrawalsTbody.innerHTML = `<tr><td colspan="5" class="pnl-text-center">{{ __('No Data') }}</td></tr>`;
        topUsersContainer.innerHTML = [
            { name: "User 1", avatar: defaultAvatar },
            { name: "User 2", avatar: defaultAvatar },
            { name: "User 3", avatar: defaultAvatar },
            { name: "User 4", avatar: defaultAvatar },
            { name: "User 5", avatar: defaultAvatar },
        ].map(u => `
            <div class="pnl-person">
                <span class="pnl-av pnl-av--lg"><img src="${escapeHtml(u.avatar)}" alt=""></span>
                <strong>${escapeHtml(u.name)}</strong>
            </div>
        `).join('');
    }


}

/* =======================
   Chart Loader
======================= */
function renderShipmentsChart(canvasId, labels=[], values=[]) {
    if(!Array.isArray(labels) || !Array.isArray(values)) return;
    const canvas = document.getElementById(canvasId);
    if(!canvas) return;
    const ctx = canvas.getContext('2d');
    if(shipmentsChart) shipmentsChart.destroy();
    shipmentsChart = new Chart(ctx, {
        type: 'bar',
        data: { labels, datasets:[{label:'{{ __('Charge Revenue') }}', data: values, backgroundColor: PanelChart.series(1), borderRadius:8, maxBarThickness:50}] },
        options: {
            responsive:true,
            maintainAspectRatio:false,
            animation:{duration:900, easing:'easeOutQuart'},
            plugins:{legend:{display:true, position:'bottom'},
                     tooltip:{callbacks:{label: ctx => `${ctx.dataset.label}: ${ctx.raw.toLocaleString()} $`}}},
            scales:{x:{grid:{display:false}}, y:{beginAtZero:true,ticks:{callback:v=>v.toLocaleString()}}}
        }
    });
}

async function loadFinanceChart() {
    try {
        const { from, to, days } = getFilters();
        const res = await fetch(`/${routePrefix}/dashboard/finance/chart?from=${from}&to=${to}&days=${days}`);
        if(!res.ok) throw new Error(res.statusText);
        const data = await res.json();
        const labels = Array.from(data.labels ?? []);
        const values = Array.from(data.values ?? []).map(v=>Number(v)||0);
        renderShipmentsChart('shipmentsChart', labels, values);
    } catch(err) {
        console.error('Chart load error:', err);
    }
}


/* =======================
   Events
======================= */


function initOverviewTab() {
    loadFinanceCards();
    loadFinanceTables();
    loadFinanceChart();
}

// Load immediately - no DOM waiting, no PJAX reloading
initOverviewTab();

document.getElementById('applyFilter')?.addEventListener('click', () => {
    loadFinanceCards();
    loadFinanceTables();
    loadFinanceChart();
});

document.getElementById('filterChart')?.addEventListener('change', () => {
    loadFinanceCards();
    loadFinanceChart();
});

document.getElementById('toggleFilter').addEventListener('click', function() {
    const card = document.getElementById('filterCard');
    card.hidden = !card.hidden;
});
    // Functions other widgets and the tab loader call by name stay global; everything
    // else is private, so a second pjax visit re-declares nothing.
    window.getFilters = getFilters;
    window.animateAmount = animateAmount;
    window.renderStatusBadge = renderStatusBadge;
    window.loadFinanceCards = loadFinanceCards;
    window.loadFinanceTables = loadFinanceTables;
    window.renderShipmentsChart = renderShipmentsChart;
    window.loadFinanceChart = loadFinanceChart;
    window.initOverviewTab = initOverviewTab;
})();
</script>
