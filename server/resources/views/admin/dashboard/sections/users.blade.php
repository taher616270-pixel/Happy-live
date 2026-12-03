{{-- The base's Users section of the Overview (design: the dashboard-stats kit): the total and the new / active users over day, week and month, who is online,
     the sign-ups of 30 days, the standing of the accounts, the platforms and the app versions - one answer of statistics/overview-users fills it all (five minutes
     old at most). The Users tab of the dashboard and the User Statistics page both draw this view (nothing is copied between them). What an installed feature adds
     to the users' numbers comes through its own 'dashboard.card' slots, drawn at the end. Needs $statsBase (admin, a registered panel key, or a feature's statistics page). --}}
@php
    $periodLabels = fn (string ...$l) => array_combine(['d', 'w', 'm'], $l);
    $link = fn (string $query = '') => admin_url('users') . $query;
@endphp
<div id="ov-users" class="pnl-dsec__stack">
    <x-panel.stat-grid>
        <x-panel.stat-card id="ov-total" data-card="users.total" :label="__('Total users')" icon="fa fa-users" tone="accent" loading :href="$link()" :more="__('View all')" />
        <x-panel.stat-card id="ov-new" data-card="users.new" :label="__('New users')" tone="success" loading :periods="$periodLabels(__('Day'), __('Week'), __('Month'))" />
        <x-panel.stat-card id="ov-active" data-card="users.active" :label="__('Active users')" tone="info" loading :periods="$periodLabels(__('DAU'), __('WAU'), __('MAU'))" :help="__('Active today: opened the app at least once today')" />
        <x-panel.stat-card id="ov-online" data-card="users.online" :label="__('Online now')" icon="fa fa-signal" tone="warning" loading :help="__('Online now: in the app right now')" :href="$link('?online=1')" :more="__('View all')" />
    </x-panel.stat-grid>

    <div class="pnl-grid pnl-grid--wide">
        <x-panel.chart-card data-card="users.signups" :title="__('New sign-ups')" :subtitle="__('Per day, last 30 days')" canvas="ov-signups-chart" :height="280">
            <x-slot:header><span class="pnl-card__desc">{{ __('Total') }} <b dir="ltr" id="ov-signups-total">0</b></span></x-slot:header>
        </x-panel.chart-card>

        <x-panel.card data-card="users.accounts" :title="__('Accounts')" :subtitle="__('Standing of every account')">
            <x-panel.kv :items="[[__('Active accounts'), '0', null, null, 'ov-acc-active'], [__('Banned'), '0', null, 'danger', 'ov-acc-banned'], [__('Deleted'), '0', __('closed by the user or an admin'), null, 'ov-acc-deleted']]" />
        </x-panel.card>
    </div>

    <div class="pnl-grid pnl-grid--even">
        <x-panel.card data-card="users.platforms" :title="__('Platforms')" :subtitle="__('Devices seen in the last 30 days')">
            <ul class="pnl-rank pnl-rank--lg" id="ov-platforms"></ul>
        </x-panel.card>
        <x-panel.card data-card="users.versions" :title="__('App versions')" :subtitle="__('The five most used, last 30 days')">
            <ul class="pnl-rank pnl-rank--lg" id="ov-versions"></ul>
        </x-panel.card>
    </div>

    @php
        $cardPortal = $dashboardPortal ?? $statsBase ?? 'admin';
        $cardViews = array_values(array_filter(array_column(array_filter(\App\Admin\Support\PanelSlots::all('dashboard.card'), fn ($c) => \App\Admin\Support\PanelSlots::availableIn($c, $cardPortal)), 'view')));
    @endphp
    @if($cardViews !== [])
    <div class="pnl-grid pnl-grid--even">
        @foreach($cardViews as $cardView)@include($cardView)@endforeach
    </div>
    @endif
</div>

@include('admin.partials.chartjs')
<script data-exec-on-popstate>
    panelReady(function () {
        var root = document.getElementById('ov-users');
        if (!root) { return; }
        @php
        $usrT = ['empty' => __('No data in this period'), 'newIn30' => __('new in the last 30 days'), 'older' => __('Older'), 'failed' => __('Error loading stats'),
            'hints' => ['new' => ['d' => __('vs yesterday'), 'w' => __('vs last week'), 'm' => __('vs last month')], 'active' => ['d' => __('vs yesterday'), 'w' => __('vs last week'), 'm' => __('vs last month')],
            'activeHelp' => ['d' => __('Active today: opened the app at least once today'), 'w' => __('Active this week: opened the app every day from the start of the week until today'), 'm' => __('Active this month: opened the app at least once in every week from the start of the month until today')]]];
        @endphp
        var T = {!! \Illuminate\Support\Js::from($usrT) !!};
        var byId = function (id) { return document.getElementById(id); };
        var fmt = function (n) { return Number(n || 0).toLocaleString(); };

        function fillTile(tile, data) {
            tile.classList.remove('is-loading');
            var value = tile.querySelector('.pnl-stat__value bdi');
            if (value) { value.textContent = fmt(data.value); }
        }

        function periods(tile, data, hints, helps) {
            var out = {};
            Object.keys(data).forEach(function (k) { out[k] = {value: data[k].value, change: data[k].change, hint: hints[k], help: helps ? helps[k] : undefined}; });
            window.PanelStat.fill(tile, out);
        }

        function foot(tile, up, text, hint) {
            var el = tile.querySelector('.pnl-stat__foot');
            if (!el) { el = document.createElement('div'); el.className = 'pnl-stat__foot'; tile.appendChild(el); }
            el.textContent = '';
            if (text) {
                var delta = document.createElement('span');
                delta.className = 'pnl-delta';
                var arrow = document.createElement('i');
                arrow.className = 'fa fa-arrow-' + (up ? 'up' : 'down');
                delta.append(arrow, document.createTextNode(text));
                el.append(delta);
            }
            if (hint) {
                var h = document.createElement('span');
                h.className = 'pnl-stat__hint';
                h.textContent = hint;
                el.append(h);
            }
        }

        function rows(list, items, color) {
            list.textContent = '';
            if (!items.length) {
                var empty = document.createElement('li');
                empty.className = 'pnl-rank__empty';
                empty.textContent = T.empty;
                list.append(empty);
                return;
            }
            items.forEach(function (item, i) {
                var li = document.createElement('li');
                var name = document.createElement('span');
                name.dir = 'ltr';
                name.textContent = item.other ? T.older : item.label;
                var value = document.createElement('b');
                value.dir = 'ltr';
                value.textContent = fmt(item.value);
                var share = document.createElement('small');
                share.textContent = item.share + '%';
                value.append(share);
                var bar = document.createElement('div');
                bar.className = 'pnl-rank__bar';
                var fill = document.createElement('i');
                fill.style.setProperty('--w', Math.max(item.share, 1) + '%');
                fill.style.setProperty('--c', item.other ? 'var(--text-muted)' : color(i));
                bar.append(fill);
                li.append(name, value, bar);
                list.append(li);
            });
        }

        panelJson('{{ url($statsBase . "/statistics/overview-users") }}').then(function (d) {
            var total = byId('ov-total');
            fillTile(total, {value: d.total});
            foot(total, true, '+' + fmt(d.new30), T.newIn30);
            periods(byId('ov-new'), d.new, T.hints.new);
            periods(byId('ov-active'), d.active, T.hints.active, T.hints.activeHelp);
            fillTile(byId('ov-online'), {value: d.online});

            byId('ov-acc-active').textContent = fmt(d.accounts.active);
            byId('ov-acc-banned').textContent = fmt(d.accounts.banned);
            byId('ov-acc-deleted').textContent = fmt(d.accounts.deleted);
            var banned = byId('ov-acc-banned').closest('li').querySelector('span');
            var small = banned.querySelector('small') || banned.appendChild(document.createElement('small'));
            small.textContent = d.accounts.bannedShare + '% · ' + fmt(d.accounts.bannedThisMonth) + ' ' + @json(__('this month'));

            byId('ov-signups-total').textContent = fmt(d.signups.data.reduce(function (a, b) { return a + b; }, 0));
            new Chart(byId('ov-signups-chart').getContext('2d'), {
                type: 'line',
                data: {labels: d.signups.labels, datasets: [{data: d.signups.data, borderColor: PanelChart.series(1), backgroundColor: PanelChart.series(1, 0.12)}]},
                options: PanelChart.line()
            });

            rows(byId('ov-platforms'), d.platforms, function (i) { return PanelChart.series(i + 1); });
            rows(byId('ov-versions'), d.versions, function () { return PanelChart.series(1); });
        }).catch(function () {
            window.adminToast({type: 'error', message: T.failed});
        });
    });
</script>
