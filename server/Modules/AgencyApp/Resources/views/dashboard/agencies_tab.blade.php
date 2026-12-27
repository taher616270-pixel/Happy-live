{{--
    The body of the Agencies dashboard tab, owned by the agencies feature (PanelSlots 'dashboard.tab', key 'agencies'; its cards are the
    feature's 'dashboard.card' slots). The two gift charts (top senders / receivers of an agency's members) are the gifts' own data
    endpoints: they come in only when the gifts feature registered them, and a server without them draws nothing in their place.
--}}
@include('agencyapp::dashboard.agency_stats')
<div class="stats-masonry">
    <div class="widget-slot-premium">@include('agencyapp::dashboard.agencies_targets_chart')</div>
    @if(\App\Admin\Support\PanelSlots::get('dashboard.card', 'topSender'))<div class="widget-slot-premium">@includeIf('gifts::dashboard.top_senders_chart')</div>@endif
    @if(\App\Admin\Support\PanelSlots::get('dashboard.card', 'topReceiver'))<div class="widget-slot-premium">@includeIf('gifts::dashboard.top_receivers_chart')</div>@endif
    <div class="widget-slot-premium">@include('agencyapp::dashboard.agencies_compare_chart')</div>
</div>
<script>
(function () {
    // what the dashboard's tab switcher asks for when the Agencies tab is shown: the loaders of this tab's widgets
    window.dashboardTabInit = window.dashboardTabInit || {};
    window.dashboardTabInit.agencies = function () {
        ['loadAgenciesTargetsChart', 'loadTopSendersChart', 'loadTopReceiversChart', 'loadAgenciesCompareChart', 'updateAgencyStats'].forEach(function (name) {
            if (typeof window[name] === 'function') { window[name](); }
        });
    };
})();
</script>
