<x-panel.chart-card tone="warning" :title="__('Agencies Target Comparison')" canvas="agenciesCompareChart" :height="500" />

@include('admin.partials.chartjs')

<script>
function loadAgenciesCompareChart() {
    const canvas = document.getElementById("agenciesCompareChart");
    if (!canvas) return;

    // Check if chart already exists
    if (window.agenciesCompareChartInstance) {
        window.agenciesCompareChartInstance.destroy();
    }

    fetch("/{{ $statsBase }}/statistics/comparison-agencies-target", { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(function (res) { return res.json(); })
        .then(function (response) {
            const ctx = canvas.getContext("2d");

            window.agenciesCompareChartInstance = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: [
                        "{{ __('Achieved Targets') }}",
                        "{{ __('Not Achieved') }}"
                    ],
                    datasets: [{
                        label: "{{ __('Agencies') }}",
                        data: [response.achieved, response.notAchieved],
                        backgroundColor: [PanelChart.token('--success'), PanelChart.token('--danger')]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        title: {
                            display: true,
                            text: "{{ __('Comparison of Agencies Achieved vs Not Achieved') }}"
                        }
                    },
                    scales: { y: { beginAtZero: true, precision: 0 } }
                }
            });
        })
        .catch(function (error) {
            console.error('Error fetching agency comparison data:', error);
        });
}

// Load immediately - no DOM waiting, no multiple event listeners
loadAgenciesCompareChart();
</script>
