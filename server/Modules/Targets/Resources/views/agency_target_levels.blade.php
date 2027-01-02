{{-- The levels of the target: the ladder only. Each level: the host's diamonds, their dollar value at the coin price (shown),
     the conditions, and the host's, the agency's, the BD's (with the add-on) and the app's percentages of the value, together 100. The
     dollars beside each percentage are worked out as typed; the server works them out again on save, at the price of that moment.
     Everything comes from the kit; no colour, no inline style. --}}
@php
    $errorItems = [];
    foreach ($errors->keys() as $key) {
        $errorItems[] = ['message' => $errors->first($key), 'target' => str_replace('.', '-', $key)];
    }
    $levelRows = array_values($levels);
    $pageTexts = [
        'remove' => __('agency_target_settings_remove_level_confirm'),
        'threshold_order' => __('agency_target_settings_threshold_must_grow_live'),
        'sum' => __('agency_target_percents_total'),
    ];
    $exportUrl = fn (string $path) => admin_url($path) . '?' . http_build_query(['columns' => \Modules\Targets\Http\Controllers\Admin\AgencyTargetSettingsController::EXPORT_COLUMNS]);
@endphp

<div class="pnl-settings">
    <x-panel.page-head :title="__('agency_target_levels_title')" :description="__('agency_target_levels_description')" />

<form method="POST" action="{{ admin_url('agency-target-levels') }}" id="agency_target_levels_form" class="pnl-form" data-coin-rate="{{ $coinRate ?? '' }}">
    @csrf

    @if ($unitsAreLive)
        <x-panel.alert tone="warning" id="agency_target_not_live">{{ __('agency_target_levels_not_live') }}</x-panel.alert>
    @endif
    @if (session('agency_target_saved'))
        <x-panel.alert tone="success">{{ session('agency_target_saved') }}</x-panel.alert>
    @endif
    @if ($errorItems !== [])
        <x-panel.error-summary :items="$errorItems" />
    @endif

    @if ($coinRate === null)
        <x-panel.alert tone="danger" id="agency_target_no_price">{{ __('agency_target_coin_price_not_set') }}</x-panel.alert>
    @else
        <x-panel.alert tone="info" id="agency_target_price">{{ __('agency_target_coin_price_is', ['coins' => number_format($coinRate)]) }}@if ($splitAt !== null && $splitAt !== $coinRate) {{ __('agency_target_split_at_another_price', ['coins' => number_format($splitAt)]) }}@endif</x-panel.alert>
    @endif
    @if ($typedInDollars)
        <x-panel.alert tone="warning" id="agency_target_typed_in_dollars">{{ __('agency_target_levels_typed_in_dollars') }}</x-panel.alert>
    @endif

    <x-panel.table :title="__('agency_target_levels_title')" mobile="stack" id="agency_target_levels">
        <x-slot:actions>
            <x-panel.button variant="secondary" size="sm" icon="fa fa-plus" id="agency_target_add_level" data-add-level :hidden="$levelRows === []">{{ __('agency_target_settings_add_level') }}</x-panel.button>
            @if ($ladderInForce)
                {{-- the two exports wrap together: on a phone "add level" keeps its row and they sit side by side under it --}}
                <div class="pnl-actions" id="agency_target_exports">
                    <x-panel.button variant="ghost" size="sm" icon="fa fa-file-pdf-o" id="agency_target_export_pdf" :href="$exportUrl('download-target-pdf')" target="_blank">{{ __('agency_target_settings_export_pdf') }}</x-panel.button>
                    <x-panel.button variant="ghost" size="sm" icon="fa fa-file-excel-o" id="agency_target_export_excel" :href="$exportUrl('download-target-excel')">{{ __('agency_target_settings_export_excel') }}</x-panel.button>
                </div>
            @endif
        </x-slot:actions>

        @if ($errors->has('levels'))
            <x-panel.alert tone="danger">{{ $errors->first('levels') }}</x-panel.alert>
        @endif

        <div id="agency_target_levels_empty" {{ $levelRows !== [] ? 'hidden' : '' }}>
            <x-panel.empty :title="__('agency_target_settings_no_levels')" icon="fa fa-signal">
                {{ __('agency_target_settings_no_levels_help') }}
                <x-slot:action>
                    <x-panel.button variant="primary" icon="fa fa-plus" data-add-level>{{ __('agency_target_settings_add_first_level') }}</x-panel.button>
                </x-slot:action>
            </x-panel.empty>
        </div>

        <table class="pnl-table" id="agency_target_levels_table" {{ $levelRows === [] ? 'hidden' : '' }}>
            <thead>
                <tr>
                    <th class="lvl">{{ __('agency_target_settings_level') }}</th>
                    <th>{{ __('agency_target_settings_threshold') }}</th>
                    <th>{{ __('agency_target_settings_hours_days') }}</th>
                    <th>{{ __('agency_target_part_host') }}</th>
                    <th>{{ __('agency_target_part_agency') }}</th>
                    @if ($bdInstalled)<th>{{ __('agency_target_part_bd') }}</th>@endif
                    <th>{{ __('agency_target_part_app') }}</th>
                    <th class="pnl-table__actions"><span class="pnl-sr">{{ __('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody data-level-rows>
                @foreach ($levelRows as $i => $row)
                    @include('targets::partials.agency_target_level_row', ['i' => $i, 'row' => $row, 'bdInstalled' => $bdInstalled, 'errors' => $errors])
                @endforeach
            </tbody>
        </table>

        <template id="agency_target_level_template">
            @include('targets::partials.agency_target_level_row', ['i' => '__INDEX__', 'row' => [], 'bdInstalled' => $bdInstalled, 'errors' => null])
        </template>
    </x-panel.table>

    @if ($errors->has('form'))
        <x-panel.alert tone="danger">{{ $errors->first('form') }}</x-panel.alert>
    @endif

    <x-panel.save-bar :more="false" attached :cancel="admin_url('agency-target-levels')" />
</form>
</div>

<script>
(function () {
    var form = document.getElementById('agency_target_levels_form');
    if (!form) return;
    var rate = parseInt(form.getAttribute('data-coin-rate') || '0', 10);
    var rows = form.querySelector('[data-level-rows]');
    var table = document.getElementById('agency_target_levels_table');
    var empty = document.getElementById('agency_target_levels_empty');
    var addTop = document.getElementById('agency_target_add_level');
    var template = document.getElementById('agency_target_level_template');
    var texts = @json($pageTexts);

    function levelRows() { return rows ? [].slice.call(rows.querySelectorAll('tr[data-level]')) : []; }
    // the server's rounding: the host in cents, the others at four decimals, each cut down; shown with two decimals
    function cut(value, places) { var f = Math.pow(10, places); return Math.floor(value * f + 1e-9) / f; }
    function money(v) { return '$' + v.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    // the diamonds are typed with thousands separators; the digits alone are posted (the server reads the digits too)
    function digits(input) { return ((input || {}).value || '').replace(/[^0-9]/g, ''); }
    function group(input) { var d = digits(input); input.value = d === '' ? '' : d.replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
    function priceRow(tr) {
        var typed = tr.querySelector('[data-diamonds]');
        if (typed) typed.classList.toggle('is-long', digits(typed).length > 12);
        var diamonds = parseInt(digits(typed) || '0', 10);
        var valueBox = tr.querySelector('[data-value-usd]');
        var value = rate > 0 && diamonds > 0 ? cut(diamonds / rate, 4) : null;
        if (valueBox) valueBox.textContent = value === null ? '—' : money(value);
        var total = 0;
        tr.querySelectorAll('[data-percent]').forEach(function (input) {
            var p = parseFloat(input.value || '0'); total += isNaN(p) ? 0 : p;
            var box = tr.querySelector('[data-share="' + input.getAttribute('data-percent') + '"]');
            if (!box) return;
            box.textContent = value === null || input.value === '' ? '—' : money(cut(diamonds * p / (rate * 100), input.getAttribute('data-percent') === 'host' ? 2 : 4));
        });
        var app = tr.querySelector('[data-percent="app"]');
        var bad = Math.abs(total - 100) > 0.0001 && [].some.call(tr.querySelectorAll('[data-percent]'), function (i) { return i.value !== ''; });
        if (app) { app.classList.toggle('is-invalid', bad); app.setCustomValidity(bad ? texts.sum.replace(':total', total.toFixed(2)) : ''); }
        // the four make 100: an accent chip; otherwise a danger one with the total (a row with percents typed is refused by the browser, setCustomValidity)
        var off = Math.abs(total - 100) > 0.0001;
        var chip = tr.querySelector('[data-total]');
        var shown = chip && chip.querySelector('[data-total-value]');
        if (shown) shown.textContent = (Math.round(total * 100) / 100) + '%';
        if (chip) { chip.classList.toggle('pnl-badge--accent', !off); chip.classList.toggle('pnl-badge--danger', off); }
    }
    function renumber() {
        levelRows().forEach(function (tr, i) {
            tr.querySelector('.lvl').textContent = i + 1;
            tr.querySelectorAll('input').forEach(function (input) {
                input.name = input.name.replace(/levels\[[^\]]*\]/, 'levels[' + i + ']');
                input.id = input.id.replace(/levels-[^-]*-/, 'levels-' + i + '-');
            });
            priceRow(tr);
        });
        var n = levelRows().length;
        if (table) table.hidden = n === 0;
        if (empty) empty.hidden = n !== 0;
        if (addTop) addTop.hidden = n === 0;
    }
    function addLevel() {
        if (!template || !rows) return;
        var holder = document.createElement('tbody');
        holder.innerHTML = template.innerHTML.replace(/__INDEX__/g, String(levelRows().length)).trim();
        var tr = holder.querySelector('tr');
        rows.appendChild(tr);
        renumber();
        var first = tr.querySelector('[data-diamonds]'); if (first) first.focus();
    }
    form.addEventListener('click', function (e) {
        var add = e.target.closest('[data-add-level]'); if (add) { e.preventDefault(); addLevel(); return; }
        var del = e.target.closest('[data-remove-level]');
        if (del) {
            e.preventDefault();
            var tr = del.closest('tr[data-level]');
            var hasValues = [].some.call(tr.querySelectorAll('input'), function (i) { return i.value !== ''; });
            var go = function () { tr.remove(); renumber(); };
            if (hasValues && window.adminConfirm) { window.adminConfirm({message: texts.remove, tone: 'warning'}).then(function (yes) { if (yes) go(); }); } else { go(); }
        }
    });
    function validateOrder() {
        var previous = 0;
        levelRows().forEach(function (tr) {
            var input = tr.querySelector('[data-diamonds]');
            var v = parseInt(digits(input), 10);
            var bad = input.value !== '' && !(v > previous);
            input.classList.toggle('is-invalid', bad);
            input.setCustomValidity(bad ? texts.threshold_order : '');
            if (v > previous) previous = v;
        });
    }
    form.addEventListener('input', function (e) { var tr = e.target.closest('tr[data-level]'); if (tr) { if (e.target.hasAttribute('data-diamonds')) group(e.target); priceRow(tr); validateOrder(); } });
    form.addEventListener('submit', function () { form.querySelectorAll('[data-diamonds]').forEach(function (i) { i.value = digits(i); }); });
    renumber(); validateOrder();
})();
</script>
