<x-panel.chart-card tone="info" :title="__('Peak Hour Analytics')" canvas="peakChart" :height="367">
    <x-slot:header>
        <select id="peak-filter" class="pnl-select pnl-w-200">
        <option value="day">{{ __('Today') }}</option>
        <option value="week">{{ __('This Week') }}</option>
        <option value="month">{{ __('This Month') }}</option>
        </select>
    </x-slot:header>
</x-panel.chart-card>

@php
    $fetchUrl = url($statsBase . '/statistics/peak-hours');   // absolute: a relative one resolved against the page the chart was loaded into (admin/admin/...)
@endphp

@include('admin.partials.chartjs')

<script>
(function () {
    var translations = {
        count_sessions: "{{ __('count_sessions') }}",

    };

    var peakChart;

    function renderChart(labels, data) {
        const ctx = document.getElementById('peakChart').getContext('2d');

        if (peakChart) {
            peakChart.destroy();
        }

        peakChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: translations.count_sessions,
                    data: data,
                    backgroundColor: PanelChart.series(1, 0.6),
                    borderColor: PanelChart.series(1),
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1 }
                    }
                }
            }
        });
    }

    function loadPeakData(period = 'day') {
        panelJson("{{ $fetchUrl }}", { period: period })
            .then(function (res) {
                if (res.success) {
                    renderChart(res.labels, res.data);
                } else {
                    renderChart([], []);
                }
            });
    }

    document.getElementById('peak-filter').addEventListener('change', function () {
        loadPeakData(this.value);
    });

    // Execute immediately - this is the key!
    loadPeakData();
    // Functions other widgets and the tab loader call by name stay global; everything
    // else is private, so a second pjax visit re-declares nothing.
    window.renderChart = renderChart;
    window.loadPeakData = loadPeakData;
})();
</script>
