{{--
    The "Rooms" tab of the dashboards, owned by the voice rooms. The dashboard draws it through its 'dashboard.tab' slot (label Rooms,
    icon fa-home, view voice_rooms::dashboard.rooms_tab) once the base stops carrying the tab itself; without the voice rooms there is no
    tab and none of these widgets. The tab body is one column: the room counters, then the charts.

    Other features' charts that sit in this tab come in softly: a server without them draws nothing in their place.
--}}
@include('voice_rooms::dashboard.room_stats')
<div class="pnl-grid pnl-grid--even">
    <div class="widget-slot">@include('voice_rooms::dashboard.rooms_distribution_chart')</div>
    <div class="widget-slot">@include('voice_rooms::dashboard.rooms_activity_chart')</div>
    {{-- the gifted rooms add up the gifts' prices (money): the platform admin's only, as its card is --}}
    @if ($showPlatformProfit ?? true)
        <div class="widget-slot">@include('voice_rooms::dashboard.top_gifted_rooms_chart')</div>
    @endif
    <div class="widget-slot">@include('voice_rooms::dashboard.avg_session_duration_chart')</div>
</div>
<script>
(function () {
    // What the dashboard's tab switcher asks for when the Rooms tab is shown: the loaders of this tab's widgets (each one guards itself
    // against loading twice), and the flags they leave behind are let go when the page is left by pjax.
    window.dashboardTabInit = window.dashboardTabInit || {};
    window.dashboardTabInit.rooms = function () {
        ['loadRoomsDistribution', 'loadRoomsActivity', 'loadTopGiftedRooms', 'loadAvgSessionDuration', 'updateRoomStats'].forEach(function (name) {
            if (typeof window[name] === 'function') {
                window[name]();
            }
        });
    };
    // the flags the widgets leave behind: the dashboard lets them go when the page is left by pjax
    window.dashboardLoadedFlags = (window.dashboardLoadedFlags || []).concat(['roomsActivityLoaded', 'roomsDistributionLoaded', 'roomStatsLoaded', 'avgSessionDurationLoaded']);
})();
</script>
