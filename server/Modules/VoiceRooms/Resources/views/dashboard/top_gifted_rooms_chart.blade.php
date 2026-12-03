<x-panel.chart-card tone="info" :title="__('Top 10 Rooms by Gifts Sent')" canvas="giftedRoomsChart" :fill="false" />

@include('admin.partials.chartjs')

<script>
    window.dashboardLoadedFlags = (window.dashboardLoadedFlags || []).concat(['topGiftedRoomsLoaded']);
    function loadTopGiftedRooms() {
        if (window.topGiftedRoomsLoaded) return;
        window.topGiftedRoomsLoaded = true;
        panelJson("{{ url($statsBase . '/statistics/top-room-gifts') }}")
            .then(function (response) {
                new Chart(document.getElementById('giftedRoomsChart').getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: response.labels,
                        datasets: [{
                            label: '{{ __("Total Gifts") }}',
                            data: response.data,
                            backgroundColor: response.labels.map(function (label, i) { return PanelChart.series(i + 1, 0.8); })
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        plugins: { legend: { display: false }, tooltip: { enabled: true } },
                        scales: { x: { beginAtZero: true } }
                    }
                });
            })
            .catch(function (err) { console.error("Error loading chart data:", err); });
    }

    loadTopGiftedRooms();
</script>
