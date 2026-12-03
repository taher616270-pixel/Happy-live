@php
    // a tile opens the page of the panel the dashboard is in: /admin/..., /region/... or /country/...
    $panelBase = in_array($statsBase ?? 'admin', ['admin', 'region', 'country'], true) ? ($statsBase ?? 'admin') : 'admin';
    $extraStats = \Modules\VoiceRooms\Services\RoomDashboardCards::extraStats();
@endphp
<x-panel.stat-grid class="stats-container">
    <x-panel.stat-card :label="__('Audio Rooms')" value="--" icon="fa-solid fa-headphones" :value-attrs="['id' => 'audioRooms']" :href="url($panelBase . '/rooms?online=1')" :more="__('more')" />
    @foreach ($extraStats as $stat)
        <x-panel.stat-card :label="__($stat['label'])" value="--" :icon="$stat['icon']" :value-attrs="['id' => 'roomStat_' . $stat['key'], 'data-room-stat' => $stat['key']]" :href="$stat['href'] ? url($panelBase . '/' . $stat['href']) : null" :more="__('more')" />
    @endforeach
</x-panel.stat-grid>
<script>
    function updateRoomStats() {
        if (!window.roomStatsLoaded) {
            window.roomStatsLoaded = true;
            panelJson('{{ url($panelBase . "/statistics/room-stats") }}')
                .then(function (data) {
                    document.getElementById('audioRooms').innerText = data.audio;
                    document.querySelectorAll('[data-room-stat]').forEach(function (el) {
                        var value = data[el.getAttribute('data-room-stat')];
                        if (value !== undefined) { el.innerText = value; }
                    });
                })
                .catch(function (err) { console.error('Error loading room stats:', err); });
        }
    }

    updateRoomStats();
</script>
