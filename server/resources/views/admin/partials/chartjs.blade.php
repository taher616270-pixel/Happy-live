{{--
    Chart.js, printed once per render. The dashboard widgets used to print their
    own <script> tag each (14 on the home page, 205KB parsed 14 times); include this
    instead of the tag. @once keys on the render pass, so a widget fetched on its
    own over AJAX still gets its tag.
--}}
@once
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
{{-- A canvas that already holds a chart (a page opened again by pjax, a widget redrawn) is released before the new one is drawn: no "Canvas is already in use". --}}
<script>
    (function () {
        var Base = window.Chart;
        if (!Base || Base.__pnlSafe) return;
        class SafeChart extends Base {
            constructor(ctx, config) {
                var el = ctx && ctx.canvas ? ctx.canvas : ctx;
                var old = typeof Base.getChart === 'function' ? Base.getChart(el) : null;
                if (old) old.destroy();
                super(ctx, config);
            }
        }
        SafeChart.__pnlSafe = true;
        window.Chart = SafeChart;
    })();
</script>
{{-- The colours of a chart come from the panel's tokens (--chart-1..6, --success, --danger, --chart-grid, --chart-axis), read when the chart is drawn, so the light and the
     dark theme and the client's accent are one source: PanelChart.series(n, alpha) is the nth chart colour (1..6, wrapping), PanelChart.token('--success', alpha) any token. --}}
<script>
    window.PanelChart = window.PanelChart || (function () {
        function raw(name) {
            return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        }

        // a token's colour with the given opacity (Chart.js's own colour parser: hex, rgb, hsl); a value it cannot read (a mix) is returned as it is
        function withAlpha(color, alpha) {
            if (!color || alpha === undefined || alpha === null || alpha >= 1) { return color; }
            var parsed = window.Chart && window.Chart.helpers ? window.Chart.helpers.color(color) : null;

            return parsed && parsed.valid ? parsed.alpha(alpha).rgbString() : color;
        }

        function token(name, alpha) { return withAlpha(raw(name), alpha); }

        function series(n, alpha) { return token('--chart-' + (((n - 1) % 6 + 6) % 6 + 1), alpha); }

        // Chart.js draws the axes and the grid with its own greys: the panel's tokens instead
        if (window.Chart && window.Chart.defaults) {
            window.Chart.defaults.color = raw('--chart-axis') || window.Chart.defaults.color;
            window.Chart.defaults.borderColor = raw('--chart-grid') || window.Chart.defaults.borderColor;
        }

        // the design's chart vocabulary (chart-card spec): 12px text, the legend under the chart, no vertical grid, bars at most 40 wide with a
        // 6px rounded top, the time axis mirrored in a right-to-left panel. A widget spreads its own options over bar() / donut().
        if (window.Chart && window.Chart.defaults && window.Chart.defaults.font) {
            window.Chart.defaults.font.size = 12;
            window.Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
        }
        function isRtl() { return document.documentElement.dir === 'rtl' || getComputedStyle(document.body).direction === 'rtl'; }
        function bar() {
            return {
                responsive: true, maintainAspectRatio: false,
                plugins: {legend: {position: 'bottom', labels: {boxWidth: 10, boxHeight: 10, padding: 16}}},
                datasets: {bar: {borderRadius: {topLeft: 6, topRight: 6}, maxBarThickness: 40}},
                scales: {
                    x: {reverse: isRtl(), grid: {display: false}},
                    y: {beginAtZero: true, ticks: {precision: 0}, grid: {color: raw('--chart-grid')}, border: {display: false}}
                }
            };
        }
        function line() {
            return {
                responsive: true, maintainAspectRatio: false, interaction: {mode: 'index', intersect: false},
                plugins: {legend: {display: false}},
                elements: {line: {tension: 0.35, borderWidth: 2, fill: true}, point: {radius: 0, hoverRadius: 4}},
                scales: {
                    // the first and the last date of the axis sit inside the canvas (align inner): centred on the edge tick, the first date of a right-to-left axis was cut in half by the canvas edge.
                    // Pushed inward they need room, so a date is dropped when it would come within 24px of the next one (on a phone the first two overlapped)
                    x: {reverse: isRtl(), grid: {display: false}, ticks: {maxTicksLimit: 7, maxRotation: 0, align: 'inner', autoSkipPadding: 24}},
                    y: {beginAtZero: true, ticks: {precision: 0}, grid: {color: raw('--chart-grid')}, border: {display: false}}
                }
            };
        }
        function donut() {
            return {responsive: true, maintainAspectRatio: false, cutout: '74%', spacing: 2, plugins: {legend: {display: false}}};
        }

        return { token: token, series: series, withAlpha: withAlpha, bar: bar, line: line, donut: donut, isRtl: isRtl };
    })();
</script>
@endonce
