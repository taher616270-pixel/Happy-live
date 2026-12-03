
<x-panel.chart-card tone="success" :title="__('Top Receivers')" canvas="topReceiversRadar" :height="500" />

<script>
function loadTopReceiversChart() {
    const canvas = document.getElementById("topReceiversRadar");
    if (!canvas) return;

    if (window.topReceiversChartInstance) {
        window.topReceiversChartInstance.destroy();
    }

    panelJson('{{ url($statsBase . "/statistics/top-receiver") }}')
        .then(function (response) {
            window.topReceiversChartInstance = new Chart(canvas.getContext("2d"), {
                type: 'radar',
                data: {
                    labels: response.labels,
                    datasets: [{
                        label: '{{ __("Total Received") }}',
                        data: response.data,
                        backgroundColor: PanelChart.series(2, 0.2),
                        borderColor: PanelChart.series(2, 1),
                        pointBackgroundColor: PanelChart.series(2, 1)
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        title: { display: true, text: '{{ __("Top 10 Receivers by Gifts Received") }}' }
                    },
                    scales: {
                        r: {
                            beginAtZero: true,
                            grid: { color: PanelChart.token('--border') },
                            angleLines: { color: PanelChart.token('--border') },
                            pointLabels: { font: { size: 14 } }
                        }
                    }
                }
            });
        })
        .catch(function () { console.error('Error loading top receivers chart data'); });
}

loadTopReceiversChart();
</script>
