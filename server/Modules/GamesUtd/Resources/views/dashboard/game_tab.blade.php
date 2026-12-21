<div id="game-tab-failed" hidden>
    <x-panel.alert tone="danger">
        {{ __('These numbers could not be loaded.') }}
        <x-panel.button size="sm" icon="fa fa-refresh" data-game-retry>{{ __('Retry') }}</x-panel.button>
    </x-panel.alert>
</div>

<x-panel.stat-grid size="sm">
    <x-panel.stat-card :label="__('Active Players Today')" value="…" icon="fa-solid fa-users" :value-attrs="['data-gamestat' => 'today.active_players']" />
    <x-panel.stat-card :label="__('Total Played Today')" value="…" icon="fa-solid fa-coins" :value-attrs="['data-gamestat' => 'today.total_played']" />
    <x-panel.stat-card :label="__('Total Loss Today')" value="…" icon="fa-solid fa-arrow-trend-down" :value-attrs="['data-gamestat' => 'today.total_loss']" />
    <x-panel.stat-card :label="__('Total Win Today')" value="…" icon="fa-solid fa-arrow-trend-up" :value-attrs="['data-gamestat' => 'today.total_win']" />
</x-panel.stat-grid>

<x-panel.stat-grid size="sm">
    <x-panel.stat-card :label="__('App Profit')" value="…" icon="fa-solid fa-gamepad" id="app_profit" :value-attrs="['id' => 'appProfit']" />
    <x-panel.stat-card :label="__('Total Played')" value="…" icon="fa-solid fa-layer-group" :value-attrs="['data-gamestat' => 'total.total_played']" />
    <x-panel.stat-card :label="__('Total Loss')" value="…" icon="fa-solid fa-arrow-trend-down" :value-attrs="['data-gamestat' => 'total.total_loss']" />
    <x-panel.stat-card :label="__('Total Win')" value="…" icon="fa-solid fa-arrow-trend-up" :value-attrs="['data-gamestat' => 'total.total_win']" />
</x-panel.stat-grid>

<div class="pnl-cardgrid">
    @foreach ([
        ['top-games-today-body', 'fa fa-gamepad', 'Top Games Today', 'Game'],
        ['top-games-total-body', 'fa fa-trophy', 'Top Games All Time', 'Game'],
        ['top-players-today-body', 'fa fa-user', 'Top Players Today', 'User'],
    ] as [$bodyId, $icon, $title, $who])
        <x-panel.table :title="__($title)">
            <table class="pnl-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __($who) }}</th>
                        <th>{{ __('Total Played') }}</th>
                    </tr>
                </thead>
                <tbody id="{{ $bodyId }}"></tbody>
            </table>
        </x-panel.table>
    @endforeach
</div>

{{-- The three states of a list that has no rows yet. --}}
<template id="game-row-loading"><tr><td colspan="3" class="pnl-t-muted" role="status">{{ __('Loading') }}…</td></tr></template>
<template id="game-row-empty"><tr><td colspan="3" class="pnl-t-muted">{{ __('No data') }}</td></tr></template>
<template id="game-row-failed"><tr><td colspan="3"><x-panel.empty variant="error"><x-slot:action><x-panel.button size="sm" icon="fa fa-refresh" data-game-retry>{{ __('Retry') }}</x-panel.button></x-slot:action></x-panel.empty></td></tr></template>

<script>
    (function () {
        const prefix = @json($statsBase);
        const lists = {
            games: ['top-games-today-body', 'top-games-total-body'],
            users: ['top-players-today-body'],
        };

        const showState = (bodyIds, state) => bodyIds.forEach((id) => {
            const tbody = document.getElementById(id);
            if (tbody) tbody.innerHTML = document.getElementById('game-row-' + state).innerHTML;
        });

        const escapeHtml = (text) => {
            const div = document.createElement('div');
            div.textContent = text == null ? '' : String(text);
            return div.innerHTML;
        };

        const getJson = (path) => fetch(prefix + path, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then((response) => {
                if (!response.ok) throw new Error(String(response.status));
                return response.json();
            });

        function setStat(path, value) {
            const el = document.querySelector('[data-gamestat="' + path + '"]');
            if (el) el.textContent = Number(value || 0).toLocaleString();
        }

        function gameEntityRow(index, name, image, played) {
            return `
                <tr>
                    <td>${index + 1}</td>
                    <td>
                        <span class="pnl-ucell"><img class="pnl-ucell__av" src="${escapeHtml(image)}" alt=""><span><bdi class="pnl-ucell__name">${escapeHtml(name)}</bdi></span></span>
                    </td>
                    <td><span class="pnl-badge pnl-badge--accent">${Number(played).toLocaleString()}</span></td>
                </tr>`;
        }

        function renderList(bodyId, rows, isUser) {
            const tbody = document.getElementById(bodyId);
            if (!tbody) return;
            if (!rows || rows.length === 0) {
                showState([bodyId], 'empty');
                return;
            }
            tbody.innerHTML = rows.map((r, i) =>
                gameEntityRow(i, isUser ? r.name : r.game_name, isUser ? r.avatar_url : r.game_image, r.total_played)
            ).join('');
        }

        // Runs only when the Game tab is opened. The in-flight guard keeps repeated clicks from sending duplicate
        // requests.
        let gameStatsInFlight = false;

        window.updateGameStats = function () {
            if (gameStatsInFlight) return;
            gameStatsInFlight = true;

            const failed = document.getElementById('game-tab-failed');
            showState(lists.games, 'loading');
            showState(lists.users, 'loading');

            const summary = getJson('/statistics/game-summary').then((data) => {
                failed.hidden = true;
                document.getElementById('appProfit').textContent = Number((data.total && data.total.app_profit) || 0).toLocaleString();
                ['active_players', 'total_played', 'total_loss', 'total_win'].forEach((key) => setStat('today.' + key, data.today && data.today[key]));
                ['total_played', 'total_loss', 'total_win'].forEach((key) => setStat('total.' + key, data.total && data.total[key]));
            }).catch(() => {
                failed.hidden = false;
            });

            const topGames = getJson('/statistics/game-top-games').then((data) => {
                renderList('top-games-today-body', data.today, false);
                renderList('top-games-total-body', data.total, false);
            }).catch(() => showState(lists.games, 'failed'));

            const topUsers = getJson('/statistics/game-top-users')
                .then((data) => renderList('top-players-today-body', data, true))
                .catch(() => showState(lists.users, 'failed'));

            Promise.all([summary, topGames, topUsers]).finally(() => {
                gameStatsInFlight = false;
            });
        };

        document.addEventListener('click', (event) => {
            if (event.target.closest('[data-game-retry]')) window.updateGameStats();
        });

        // Called by the dashboard's tab switcher.
        window.dashboardTabInit = window.dashboardTabInit || {};
        window.dashboardTabInit.game = function () {
            if (typeof window.updateGameStats === 'function') window.updateGameStats();
        };
    })();
</script>
