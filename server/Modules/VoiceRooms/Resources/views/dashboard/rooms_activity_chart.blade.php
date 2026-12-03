<x-panel.chart-card tone="info" :title="__('Rooms Activity Analytics')" canvas="roomsActivityChart" :height="365">
    <x-slot:header>
        <select id="rooms-activity-filter" class="pnl-select pnl-select--fit">
        <option value="day">{{ __('Last 7 Days') }}</option>
        <option value="week">{{ __('Last 4 Weeks') }}</option>
        <option value="month">{{ __('Last 6 Months') }}</option>
        </select>
    </x-slot:header>
</x-panel.chart-card>

@php
    $fetchUrl = url($statsBase . '/statistics/rooms-activity');
@endphp

@include('admin.partials.chartjs')
<script>
(function () {
    var roomsActivityChart;

    function renderRoomsActivity(labels, newRooms, inactiveRooms) {
        const ctx = document.getElementById('roomsActivityChart').getContext('2d');

        if (roomsActivityChart) {
            roomsActivityChart.destroy();
        }

        roomsActivityChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: "{{ __('New Rooms') }}",
                        data: newRooms,
                        borderColor: PanelChart.series(1),
                        backgroundColor: PanelChart.series(1, 0.3),
                        fill: true,
                        tension: 0.3
                    },
                    {
                        label: "{{ __('Inactive Rooms') }}",
                        data: inactiveRooms,
                        borderColor: PanelChart.token('--danger'),
                        backgroundColor: PanelChart.token('--danger', 0.3),
                        fill: true,
                        tension: 0.3
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'top' }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1 }
                    }
                }
            }
        });
    }
    function loadRoomsActivity(period) {
        if (!window.roomsActivityLoaded) {
            window.roomsActivityLoaded = true;
            panelJson("{{ $fetchUrl }}", { period: period || 'day' })
                .then(function (res) {
                    if (res.success) {
                        renderRoomsActivity(res.labels, res.newRooms, res.inactiveRooms);
                    } else {
                        renderRoomsActivity([], [], []);
                    }
                })
                .catch(function (error) { console.error(error); });
        }
    }

    document.getElementById('rooms-activity-filter').addEventListener('change', function () {
        // Allow filter changes to reload data
        window.roomsActivityLoaded = false;
        loadRoomsActivity(this.value);
    });

    loadRoomsActivity();
    // Functions other widgets and the tab loader call by name stay global; everything
    // else is private, so a second pjax visit re-declares nothing.
    window.renderRoomsActivity = renderRoomsActivity;
    window.loadRoomsActivity = loadRoomsActivity;
})();
</script>
