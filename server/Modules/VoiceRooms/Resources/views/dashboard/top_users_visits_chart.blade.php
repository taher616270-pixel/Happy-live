<x-panel.chart-card tone="success" :title="__('Top Users Visits')" canvas="topUsersChart" heading="h4" :bordered="false" :height="380" />

@php
    $fetchUrl = url($statsBase . '/statistics/top-users-visits');   // absolute: a relative one resolved against the page the chart was loaded into (admin/admin/...)
@endphp

@include('admin.partials.chartjs')
<script>
(function () {
    var topUsersChart;

    function loadTopUsers() {
        panelJson("{{ $fetchUrl }}")
            .then(function (data) {
                const ctx = document.getElementById('topUsersChart').getContext('2d');

                if (topUsersChart) {
                    topUsersChart.destroy();
                }

                topUsersChart = new Chart(ctx, {
                    type: 'doughnut',
                    data: {
                        labels: data.labels,
                        datasets: [{
                            label: '{{ __("Visits") }}',
                            data: data.data,
                            backgroundColor: data.labels.map(function (label, i) { return PanelChart.series(i + 1, 0.8); }),
                            borderColor: PanelChart.token('--surface'),
                            borderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                    }
                });

            })
            .catch(function (err) {
                console.error("AJAX Error:", err);
            });
    }

    // Execute immediately - this is the key!
    if (!window.topUsersLoaded) {
        window.topUsersLoaded = true;
        loadTopUsers();
    }
    // Functions other widgets and the tab loader call by name stay global; everything
    // else is private, so a second pjax visit re-declares nothing.
    window.loadTopUsers = loadTopUsers;
})();
</script>
