{{-- The Social section of the dashboard's Overview (PanelSlots 'dashboard.section'): the accounts with the most followers. Moved from the base's users section, unchanged. Needs $statsBase. --}}
<div class="pnl-grid">
<x-panel.card icon="fa fa-trophy" :title="__('Top Followers')" :subtitle="__('The accounts with the most followers')">
    <ol class="pnl-rank pnl-rank--users" id="top-followers-body" aria-live="polite">
        <li class="pnl-rank__empty"><span class="pnl-skel pnl-skel--row"></span></li>
    </ol>
</x-panel.card>
</div>

<script>
(function () {
    // Stored values (names, avatars) are data, not markup: the rows are built with the DOM, never with innerHTML.
    function loadTopFollowers() {
        panelJson('{{ url($statsBase . "/statistics/top-followers") }}')
            .then(function (data) {
                var list = document.getElementById('top-followers-body');
                if (!list) return;
                list.replaceChildren();

                var top = data.length ? Math.max.apply(null, data.map(function (u) { return Number(u.followers_count) || 0; })) : 0;
                data.forEach(function (user) {
                    var count = Number(user.followers_count) || 0;
                    var li = document.createElement('li');

                    var who = document.createElement('span');
                    who.className = 'pnl-rank__who';
                    var img = document.createElement('img');
                    img.className = 'pnl-rank__av';
                    img.alt = '';
                    img.loading = 'lazy';
                    img.src = user.avatar_url || '';
                    var name = document.createElement('span');
                    name.textContent = user.name || '';
                    who.append(img, name);

                    var value = document.createElement('b');
                    var bdi = document.createElement('bdi');
                    bdi.dir = 'ltr';
                    bdi.textContent = count.toLocaleString();
                    value.append(bdi);

                    var bar = document.createElement('span');
                    bar.className = 'pnl-rank__bar';
                    var fill = document.createElement('i');
                    fill.style.setProperty('--w', (top ? Math.round(count / top * 100) : 0) + '%');
                    bar.append(fill);

                    li.append(who, value, bar);
                    list.append(li);
                });

                if (!data.length) {
                    var empty = document.createElement('li');
                    empty.className = 'pnl-rank__empty';
                    empty.textContent = @json(__('No data in this period'));
                    list.append(empty);
                }
            })
            .catch(function () {
                console.error("Failed to load top followers data");
            });
    }

    if (!window.topFollowersLoaded) {
        window.topFollowersLoaded = true;
        window.dashboardLoadedFlags = (window.dashboardLoadedFlags || []).concat('topFollowersLoaded');
        loadTopFollowers();
    }
    window.loadTopFollowers = loadTopFollowers;
})();
</script>
