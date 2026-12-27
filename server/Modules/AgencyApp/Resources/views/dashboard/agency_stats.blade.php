@php $showsMoney = ($statsBase ?? 'admin') === 'admin'; // the dollars and the wallets are the platform admin's @endphp
<x-panel.stat-grid dense>
    <x-panel.stat-card :label="__('Agencies Count')" value="0" icon="fa-solid fa-building" :value-attrs="['data-stat' => 'agencyCount']" :href="admin_url('agencies')" :more="__('More')" />
    @if ($showsMoney)
    <x-panel.stat-card :label="__('Total Agency Earnings')" value="0" icon="fa-solid fa-building" :value-attrs="['data-stat' => 'agency_target_earnings']" :href="admin_url('agencies')" :more="__('More')" />
    <x-panel.stat-card :label="__('Total Users Earnings')" value="0" icon="fa-solid fa-money-bill" :value-attrs="['data-stat' => 'user_target_earnings']" :href="admin_url('ag/users')" :more="__('More')" />
    @endif
    <x-panel.stat-card :label="__('Active Agencies')" value="0" icon="fa-solid fa-building" :value-attrs="['data-stat' => 'activeAgencies']" :href="admin_url('agencies?active=true')" :more="__('More')" />
    <x-panel.stat-card :label="__('New Agencies Today')" value="0" icon="fa-solid fa-plus" :value-attrs="['data-stat' => 'newAgenciesToday']" :href="admin_url('agencies?created=today')" :more="__('More')" />
    <x-panel.stat-card :label="__('New Agencies This Month')" value="0" icon="fa-solid fa-calendar" :value-attrs="['data-stat' => 'newAgenciesMonth']" :href="admin_url('agencies?created=month')" :more="__('More')" />
    @if ($showsMoney)
    <x-panel.stat-card :label="__('Average Agency Wallet')" value="0" icon="fa-solid fa-money-bill" :value-attrs="['data-stat' => 'avgAgencyWallet']" :href="admin_url('agencies')" :more="__('More')" />
    @endif
    <x-panel.stat-card :label="__('Total Members in Agencies')" value="0" icon="fa-solid fa-users" :value-attrs="['data-stat' => 'totalMembers']" :href="admin_url('users?agencyMembers=1')" :more="__('More')" />
    <x-panel.stat-card :label="__('Avg Members Per Agency')" value="0" icon="fa-solid fa-user" :value-attrs="['data-stat' => 'avgMembersPerAgency']" :href="admin_url('agencies')" :more="__('More')" />
    <x-panel.stat-card :label="__('Pending Join Requests')" value="0" icon="fa-solid fa-hourglass" :value-attrs="['data-stat' => 'pendingJoins']" :href="admin_url('agencies?pending=1')" :more="__('More')" />
    <x-panel.stat-card :label="__('Diamonds Achieved by Hosts')" value="0" :icon="\App\Admin\Support\DiamondIcon::FALLBACK_CLASS" :image="\App\Admin\Support\DiamondIcon::url('host')" :value-attrs="['data-stat' => 'diamondsAchieved']" :href="admin_url('ag/users')" :more="__('More')" />
</x-panel.stat-grid>

<script>
    (function () {
        var keys = ['agencyCount', 'agency_target_earnings', 'user_target_earnings', 'activeAgencies', 'newAgenciesToday', 'newAgenciesMonth', 'avgAgencyWallet', 'totalMembers', 'avgMembersPerAgency', 'pendingJoins', 'diamondsAchieved'];

        function updateStats() {
            fetch('{{ url($statsBase . "/statistics/agency-stats") }}', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    keys.forEach(function (key) {
                        document.querySelectorAll('[data-stat="' + key + '"]').forEach(function (el) { el.textContent = data[key]; });
                    });
                })
                .catch(function () {
                    alert('{{ __("Error loading stats") }}');
                });
        }

        // The dashboard tab switcher calls this to refresh the cards when the tab is shown (card 453).
        window.updateAgencyStats = updateStats;

        // Load stats once on page load
        updateStats();
    })();
</script>
