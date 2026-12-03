
<x-panel.chart-card tone="warning" :title="__('Top Senders')" canvas="topSendersPolar" :height="500" />

@include('admin.partials.chartjs')

<script>
function loadTopSendersChart() {
    const canvas = document.getElementById("topSendersPolar");
    if (!canvas) return;

    if (window.topSendersChartInstance) {
        window.topSendersChartInstance.destroy();
    }

    panelJson("{{ url($statsBase . '/statistics/top-sender') }}")
        .then(function (response) {
            window.topSendersChartInstance = new Chart(canvas.getContext("2d"), {
                type: 'polarArea',
                data: {
                    labels: response.labels,
                    datasets: [{
                        data: response.data,
                        backgroundColor: response.labels.map(function (label, i) { return PanelChart.series(i + 1, 0.8); }),
                        borderColor: PanelChart.token('--surface'),
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'right', labels: { color: PanelChart.token('--text-primary') } },
                        title: { display: true, text: '{{ __("Top 10 Senders by Gift Value") }}' },
                        tooltip: {
                            callbacks: {
                                label: function (context) { return (context.label || '') + ': ' + context.formattedValue; }
                            }
                        }
                    },
                    scales: { r: { ticks: { display: true }, grid: { color: PanelChart.token('--border') } } }
                }
            });
        })
        .catch(function (err) { console.error("Error loading chart data:", err); });
}

loadTopSendersChart();
</script>
