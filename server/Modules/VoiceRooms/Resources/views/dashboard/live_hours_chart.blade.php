<x-panel.chart-card tone="success" :title="__('Live Hours')" canvas="liveHoursChart" heading="h4" :bordered="false" :height="380" />

@include('admin.partials.chartjs')
<script>
(function () {
    var liveHoursChart;

    function loadUsersChart() {
        const canvas = document.getElementById('liveHoursChart');
        if (!canvas) return;

        const ctx = canvas.getContext('2d');

        if (liveHoursChart) {
            liveHoursChart.destroy();
        }

        liveHoursChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: [],
                datasets: [{
                    label: '{{ __("Live Hours") }}',
                    data: [],
                    backgroundColor: PanelChart.series(1, 0.6),
                    borderColor: PanelChart.series(1),
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });

        panelJson('{{ url($statsBase . "/statistics/top-users-data") }}')
            .then(function (data) {
                liveHoursChart.data.labels = data.labels;
                liveHoursChart.data.datasets[0].data = data.data;
                liveHoursChart.update();
            })
            .catch(function (err) {
                console.error('Error loading chart data:', err);
            });
    }

    // Execute immediately - this is the key!
    loadUsersChart();

    // Functions other widgets and the tab loader call by name stay global; everything
    // else is private, so a second pjax visit re-declares nothing.
    window.loadUsersChart = loadUsersChart;
})();
</script>
