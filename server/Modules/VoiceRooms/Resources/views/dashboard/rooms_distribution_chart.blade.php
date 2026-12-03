<x-panel.chart-card tone="info" :title="__('Rooms Distribution')" canvas="roomsDistributionChart" :height="375" />

@include('admin.partials.chartjs')

<script>
    function loadRoomsDistribution() {
        if (!window.roomsDistributionLoaded) {
            window.roomsDistributionLoaded = true;
            panelJson("{{ url($statsBase . '/statistics/distribution-rooms') }}")
                .then(function (response) {
                    var ctx = document.getElementById('roomsDistributionChart').getContext('2d');
                    new Chart(ctx, {
                        type: 'doughnut',
                        data: {
                            labels: response.labels,
                            datasets: [{
                                data: response.data,
                                backgroundColor: response.labels.map(function (label, i) { return PanelChart.series(i + 1, 0.7); }),
                                borderColor: response.labels.map(function (label, i) { return PanelChart.series(i + 1); }),
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            plugins: {
                                legend: { position: 'bottom', labels: { font: { size: 14 } } },
                                tooltip: {
                                    callbacks: {
                                        label: function (context) {
                                            var label = context.label || '';
                                            var value = context.parsed;
                                            var total = context.chart._metasets[context.datasetIndex].total;
                                            var percentage = ((value / total) * 100).toFixed(1);
                                            return label + ': ' + value + ' (' + percentage + '%)';
                                        }
                                    }
                                }
                            }
                        }
                    });
                })
                .catch(function (error) { console.error('Error fetching chart data:', error); });
        }
    }

    loadRoomsDistribution();
</script>
