{{-- The unit of the target: how many of a host's diamonds make a unit, their dollar value at the coin price (shown), and the
     host's, the agency's, the BD's (with the add-on) and the app's percentages of it, together 100, each with the dollars it pays.
     Everything comes from the kit; no colour, no inline style. --}}
@php
    $errorItems = [];
    foreach ($errors->keys() as $key) {
        $errorItems[] = ['message' => $errors->first($key), 'target' => str_replace('.', '-', $key)];
    }
    $parts = ['host', 'agency'] + ($bdInstalled ? [2 => 'bd'] : []) + [3 => 'app'];
    $pageTexts = ['sum' => __('agency_target_percents_total')];
@endphp

<div class="pnl-settings">
    <x-panel.page-head :title="__('agency_target_units_title')" :description="__('agency_target_units_description')" />

<form method="POST" action="{{ admin_url('agency-target-units') }}" id="agency_target_units_form" class="pnl-form" data-coin-rate="{{ $coinRate ?? '' }}">
    @csrf

    @if (! $unitsAreLive)
        <x-panel.alert tone="warning" id="agency_target_not_live">{{ __('agency_target_units_not_live') }}</x-panel.alert>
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
        <x-panel.alert tone="warning" id="agency_target_typed_in_dollars">{{ __('agency_target_units_typed_in_dollars') }}</x-panel.alert>
    @endif
    @if ($unpricedVersion)
        {{-- a version of the percentage shapes: it prices no unit; what it held, for reading only --}}
        <x-panel.alert tone="warning" id="agency_target_no_unit_price">
            {{ __('agency_target_units_no_price_in_force') }}
            <span dir="ltr">{{ number_format((int) $unpricedVersion->unit_diamonds) }} · {{ __('agency_target_part_host') }} {{ $unpricedVersion->host_percent ?? $unpricedVersion->unit_amount }} · {{ __('agency_target_part_agency') }} {{ $unpricedVersion->agency_percent }}% · {{ __('agency_target_part_bd') }} {{ $unpricedVersion->bd_percent }}%</span>
        </x-panel.alert>
    @endif

    <x-panel.card :title="__('agency_target_units_title')" :subtitle="__('agency_target_units_help')" icon="fa fa-cubes" flush>
        <div class="pnl-tablewrap"><div class="pnl-table-host pnl-table--stack">
            <table class="pnl-table">
                <thead>
                    <tr>
                        <th>{{ __('agency_target_settings_per_diamonds') }}</th>
                        @foreach ($parts as $part)<th>{{ __('agency_target_part_' . $part) }}</th>@endforeach
                    </tr>
                </thead>
                <tbody>
                    <tr data-unit>
                        <td class="is-block" data-label="{{ __('agency_target_settings_per_diamonds') }}">
                            <div class="pnl-stack">
                                <input type="text" class="pnl-input pnl-num @error('unit.diamonds') is-invalid @enderror" id="unit-diamonds" name="unit[diamonds]" inputmode="numeric" dir="ltr" autocomplete="off" value="{{ is_numeric($unit['diamonds'] ?? null) ? number_format((int) $unit['diamonds']) : ($unit['diamonds'] ?? '') }}" data-diamonds>
                                @error('unit.diamonds')<div class="pnl-error">{{ $message }}</div>@enderror
                                <div class="pnl-hint pnl-nowrap">{{ __('agency_target_value') }}: <span dir="ltr" class="pnl-num" data-value-usd>—</span></div>
                            </div>
                        </td>
                        @foreach ($parts as $part)
                            <td class="is-block" data-label="{{ __('agency_target_part_' . $part) }}">
                                <div class="pnl-stack">
                                    <div class="pnl-group" dir="ltr"><input type="number" class="pnl-input @error('unit.' . $part . '_percent') is-invalid @enderror" id="unit-{{ $part }}_percent" name="unit[{{ $part }}_percent]" inputmode="decimal" min="0" max="100" step="0.01" value="{{ $unit[$part . '_percent'] ?? '' }}" data-percent="{{ $part }}"><span class="pnl-addon">%</span></div>
                                    <div class="pnl-hint pnl-nowrap" dir="ltr" data-share="{{ $part }}">—</div>
                                    @if ($part === 'app')<x-panel.badge tone="accent" data-total>{{ __('agency_target_total') }} <span dir="ltr" data-total-value>100%</span></x-panel.badge>@endif
                                    @error('unit.' . $part . '_percent')<div class="pnl-error">{{ $message }}</div>@enderror
                                </div>
                            </td>
                        @endforeach
                    </tr>
                </tbody>
            </table>
        </div></div>
    </x-panel.card>

    @if ($errors->has('form'))
        <x-panel.alert tone="danger">{{ $errors->first('form') }}</x-panel.alert>
    @endif
    @if ($errors->has('confirm_big_change'))
        <label class="pnl-check"><input type="checkbox" name="{{ \Modules\Targets\Http\Controllers\Admin\AgencyTargetUnitsController::CONFIRM_BIG_CHANGE }}" value="1"> {{ __('agency_target_settings_confirm_big_change') }}</label>
    @endif

    <x-panel.save-bar :more="false" attached :cancel="admin_url('agency-target-units')" />
</form>
</div>

<script>
(function () {
    var form = document.getElementById('agency_target_units_form');
    if (!form) return;
    var rate = parseInt(form.getAttribute('data-coin-rate') || '0', 10);
    var texts = @json($pageTexts);
    function cut(value, places) { var f = Math.pow(10, places); return Math.floor(value * f + 1e-9) / f; }
    function money(v) { return '$' + v.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function digits(input) { return ((input || {}).value || '').replace(/[^0-9]/g, ''); }
    function group(input) { var d = digits(input); input.value = d === '' ? '' : d.replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
    function price() {
        var tr = form.querySelector('[data-unit]'); if (!tr) return;
        var typed = tr.querySelector('[data-diamonds]');
        if (typed) typed.classList.toggle('is-long', digits(typed).length > 12);
        var diamonds = parseInt(digits(typed) || '0', 10);
        var value = rate > 0 && diamonds > 0 ? cut(diamonds / rate, 4) : null;
        var box = tr.querySelector('[data-value-usd]'); if (box) box.textContent = value === null ? '—' : money(value);
        var total = 0;
        tr.querySelectorAll('[data-percent]').forEach(function (input) {
            var p = parseFloat(input.value || '0'); total += isNaN(p) ? 0 : p;
            var share = tr.querySelector('[data-share="' + input.getAttribute('data-percent') + '"]');
            if (share) share.textContent = value === null || input.value === '' ? '—' : money(cut(diamonds * p / (rate * 100), input.getAttribute('data-percent') === 'host' ? 2 : 4));
        });
        var app = tr.querySelector('[data-percent="app"]');
        var bad = Math.abs(total - 100) > 0.0001;
        if (app) { app.classList.toggle('is-invalid', bad); app.setCustomValidity(bad ? texts.sum.replace(':total', total.toFixed(2)) : ''); }
        var chip = tr.querySelector('[data-total]');
        var shown = chip && chip.querySelector('[data-total-value]');
        if (shown) shown.textContent = (Math.round(total * 100) / 100) + '%';
        if (chip) { chip.classList.toggle('pnl-badge--accent', !bad); chip.classList.toggle('pnl-badge--danger', bad); }
    }
    form.addEventListener('input', function (e) { if (e.target.hasAttribute('data-diamonds')) group(e.target); price(); });
    form.addEventListener('submit', function () { form.querySelectorAll('[data-diamonds]').forEach(function (i) { i.value = digits(i); }); });
    price();
})();
</script>
