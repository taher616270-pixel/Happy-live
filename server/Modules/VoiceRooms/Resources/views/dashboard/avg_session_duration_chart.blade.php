
    <x-panel.chart-card tone="info" :title="__('Average Session Duration per Room')" canvas="avgSessionChart" :fill="false" />

@include('admin.partials.chartjs')

<script>
    function loadAvgSessionDuration() {
        if (!window.avgSessionDurationLoaded) {
            window.avgSessionDurationLoaded = true;
            panelJson("{{ url($statsBase . '/statistics/active-rooms') }}")
                .then(function (response) {
                    var ctxAvg = document.getElementById('avgSessionChart').getContext('2d');

                    new Chart(ctxAvg, {
                        type: 'line',
                        data: {
                            labels: response.labels,
                            datasets: [{
                                label: '{{ __("Average Duration (hours)") }}',
                                data: response.data,
                                fill: false,
                                borderColor: PanelChart.series(1),
                                tension: 0.3,
                                pointBackgroundColor: PanelChart.series(2)
                            }]
                        },
                        options: {
                            responsive: true,
                            plugins: {
                                legend: { position: 'top' },
                                tooltip: {
                                    callbacks: {
                                        label: function (context) {
                                            return context.parsed.y.toFixed(2) + ' {{ __("Hours") }}';
                                        }
                                    }
                                }
                            },
                            scales: {
                                y: { beginAtZero: true, title: { display: true, text: '{{ __("Hours") }}' } },
                                x: { title: { display: true, text: '{{ __("Rooms") }}' } }
                            }
                        }
                    });
                })
                .catch(function (error) { console.error('Error loading chart data:', error); });
        }
    }

    loadAvgSessionDuration();
</script>
