{{-- Admin Dashboard --}}
{{-- eslint-disable --}}
<link href="{{ asset('vendor/fonts/inter/inter.css') }}" rel="stylesheet">

@php
    // scoped portals must never
    // see the platform's app_profit - HomePortalTrait::index() passes false
    // here explicitly. AllStatisticController doesn't set it, so it
    // defaults true.
    $showPlatformProfit = $showPlatformProfit ?? true;
    $dashboardPortal = $dashboardPortal ?? $statsBase ?? 'admin';
    $validTabs = ['#overview'];
    // the tabs the installed features registered; a tab with
    // 'visible' => Closure shows only when it answers true; the platform-profit flag marks the tab that scoped portals never see
    $featureTabs = collect(\App\Admin\Support\PanelSlots::all('dashboard.tab'))
        ->filter(fn ($tab) => \App\Admin\Support\PanelSlots::availableIn($tab, $dashboardPortal) && ($showPlatformProfit || empty($tab['platform_profit'])) && (! isset($tab['visible']) || ($tab['visible'])()))
        ->sortBy(fn ($tab) => $tab['order'] ?? 100)
        ->all();
    foreach (array_keys($featureTabs) as $featureTabKey) {
        $validTabs[] = '#' . $featureTabKey;
    }
@endphp
<div class="dashboard-container" @if(isRtl()) dir="rtl" @endif>
    <div class="tabs-container">
        <x-panel.tabs class="dash-tabs" id="statsTabs" :label="__('Dashboard')">
            <x-panel.tab id="overview-tab" icon="fa fa-line-chart" :active="true" data-tab-target="#overview" aria-controls="overview">{{ __('Overview') }}</x-panel.tab>
            @foreach($featureTabs as $featureTabKey => $featureTab)
            <x-panel.tab :id="$featureTabKey . '-tab'" :icon="'fa ' . str_replace(['fas ', 'fa-solid '], '', $featureTab['icon'])" :data-tab-target="'#' . $featureTabKey" :aria-controls="$featureTabKey">{{ __($featureTab['label']) }}</x-panel.tab>
            @endforeach
        </x-panel.tabs>

        <div class="pnl-panes" id="statsTabContent">

            <div class="tab-pane fade show active" id="overview" role="tabpanel" aria-labelledby="overview-tab">
                <div>@include('admin.dashboard.widgets.overview_base')</div>
            </div>

            @foreach($featureTabs as $featureTabKey => $featureTab)
            <div class="tab-pane fade" id="{{ $featureTabKey }}" role="tabpanel" aria-labelledby="{{ $featureTabKey }}-tab">
                <div>@include($featureTab['view'])</div>
            </div>
            @endforeach
        </div>
    </div>
</div>

@include('admin.partials.chartjs')

<script>
    // panelReady: at DOM ready on a full load, and straight away when pjax swaps the page in
    // (the document-ready event has already fired by then and never fires again).
    panelReady(function () {
        const charts = document.querySelectorAll('canvas');

        const io = new IntersectionObserver((entries, obs) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const url = entry.target.dataset.url;
                    if (url) fetch(url)
                        .then(r => r.json())
                        .then(data => {
                            const ctx = entry.target.getContext('2d');
                            new Chart(ctx, {type: 'bar', data: {labels: data.labels, datasets: [{data: data.data}]}});
                        });
                    obs.unobserve(entry.target);
                }
            });
        });
        charts.forEach(c => io.observe(c));

        // Tab persistence functionality
        const tabs = document.querySelectorAll('#statsTabs .pnl-tab');
        const tabContent = document.getElementById('statsTabContent');

        // Function to activate a tab
        function activateTab(tabId) {
            // Remove active class from all tabs
            tabs.forEach(tab => {
                tab.classList.remove('is-active');
                tab.setAttribute('aria-selected', 'false');
            });

            // Hide all tab panes
            const panes = tabContent.querySelectorAll('.tab-pane');
            panes.forEach(pane => {
                pane.classList.remove('show', 'active');
            });

            // Activate the selected tab
            const activeTab = document.querySelector(`[data-tab-target="${tabId}"]`);
            if (activeTab) {
                activeTab.classList.add('is-active');
                activeTab.setAttribute('aria-selected', 'true');
            }

            // Show the selected tab pane
            const activePane = document.querySelector(tabId);
            if (activePane) {
                activePane.classList.add('show', 'active');
            }
        }

        // Load tab from URL hash first, then fallback to localStorage
        const validTabs = @json($validTabs);
        const urlHash = window.location.hash;
        let initialTab = null;

        if (urlHash && validTabs.includes(urlHash)) {
            initialTab = urlHash;
        } else {
            const savedTab = localStorage.getItem('activeDashboardTab');
            if (savedTab && validTabs.includes(savedTab)) {
                initialTab = savedTab;
            }
        }

        if (initialTab) {
            activateTab(initialTab);
            // Update URL hash without scrolling
            history.replaceState(history.state, null, initialTab);
        }

        // Switch the pane, save the active tab and update the URL when clicked
        tabs.forEach(tab => {
            tab.addEventListener('click', function() {
                const target = this.getAttribute('data-tab-target');
                activateTab(target);
                localStorage.setItem('activeDashboardTab', target);
                // Update URL hash so the link is shareable (replaced: a tab is not a page, one Back leaves the dashboard)
                history.replaceState(history.state, null, target);
                initializeTabWidgets(target);
            });
        });

        // Handle browser back/forward navigation between tabs
        window.addEventListener('popstate', function() {
            const hash = window.location.hash;
            if (hash && validTabs.includes(hash)) {
                activateTab(hash);
                initializeTabWidgets(hash);
            }
        });

        // Function to initialize all widgets for a specific tab
        function initializeTabWidgets(tabId) {
            // Use setTimeout to ensure DOM is ready and scripts are loaded
            setTimeout(() => {
                if (tabId === '#overview') {
                    // Initialize overview tab widgets
                    if (typeof initOverviewTab === 'function') {
                        initOverviewTab();
                    }
                    // the users section's widgets (a section of the Overview) - only if not already loaded
                    if (typeof loadTopUsers === 'function' && !window.topUsersLoaded) {
                        loadTopUsers();
                    }
                    if (typeof loadWeeklySignups === 'function' && !window.weeklySignupsLoaded) {
                        loadWeeklySignups();
                    }
                    // The peak-hours widget's loader is loadPeakData (the name this call used before
                    // never existed), and it must be exported from its IIFE to be reachable here.
                    if (typeof loadPeakData === 'function') {
                        loadPeakData((document.getElementById('peak-filter') || {}).value || 'day');
                    }
                    // The users-online widget starts itself when its script runs.
                    // what the installed features draw on the overview: each registers its starter in
                    // window.dashboardOverviewInit (a list of functions) from its own view; the base knows none by name
                    (window.dashboardOverviewInit || []).forEach(function (start) {
                        try { start(); } catch (e) { console.error('dashboard overview starter failed', e); }
                    });
                } else if (window.dashboardTabInit && typeof window.dashboardTabInit[tabId.slice(1)] === 'function') {
                    // a feature's tab starts its own widgets: its view defines window.dashboardTabInit[<tab key>]
                    window.dashboardTabInit[tabId.slice(1)]();
                }
            }, 200); // Increased delay to ensure scripts are loaded
        }

        // Initialize active tab on page load
        const activeTab = document.querySelector('#statsTabs .pnl-tab.is-active');
        if (activeTab) {
            const target = activeTab.getAttribute('data-tab-target');
            setTimeout(() => initializeTabWidgets(target), 500);
        }
    });

    // Leaving the dashboard by pjax: the widgets' "already loaded" flags would
    // otherwise survive into the next visit (fresh DOM, flag still true, empty charts).
    panelOnLeave(function () {
        // the base's own widgets' flags, and the flags the installed features' widgets registered (window.dashboardLoadedFlags: a list of names)
        ['topUsersLoaded', 'weeklySignupsLoaded'].concat(window.dashboardLoadedFlags || [])
            .forEach(function (flag) { delete window[flag]; });
        // The online-users poll stops itself: users_online_chart.blade.php hooks pjax:start too.
    });
</script>
