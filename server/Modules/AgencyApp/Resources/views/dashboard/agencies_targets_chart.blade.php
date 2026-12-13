<x-panel.chart-card tone="info" :title="__('Top Agencies by Achieved Targets')" canvas="agenciesTargetsChart" :height="500" />

@include('admin.partials.chartjs')

<script>
function loadAgenciesTargetsChart() {
    const canvas = document.getElementById("agenciesTargetsChart");
    if (!canvas) return;

    // Check if chart already exists
    if (window.agenciesTargetsChartInstance) {
        window.agenciesTargetsChartInstance.destroy();
    }

    fetch("{{ url($statsBase . '/statistics/agency-target') }}", { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(function (res) { return res.json(); })
        .then(function (response) {
            const ctxTargets = canvas.getContext("2d");
            const colours = response.data.map(function (_, i) { return PanelChart.series(i + 1); });

            window.agenciesTargetsChartInstance = new Chart(ctxTargets, {
                type: 'bar',
                data: {
                    labels: response.labels,
                    datasets: [{
                        label: '{{ __("Achieved Targets") }}',
                        data: response.data,
                        backgroundColor: colours
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    indexAxis: 'y',
                    plugins: {
                        legend: { display: false },
                        tooltip: { enabled: true },
                        title: {
                            display: true,
                            text: '{{ __("Top 10 Agencies by Targets Achieved") }}'
                        }
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            ticks: { stepSize: 1 },
                            title: { display: true, text: '{{ __("Targets") }}' }
                        },
                        y: {
                            title: { display: true, text: '{{ __("Agencies") }}' }
                        }
                    }
                }
            });
        })
        .catch(function (error) {
            console.error("Error loading chart data:", error);
        });
}

// Load immediately - no DOM waiting, no multiple event listeners
loadAgenciesTargetsChart();
</script>

