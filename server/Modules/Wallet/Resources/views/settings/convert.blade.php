{{-- The Conversion tab: every conversion is a percent of the one coin price N (never above 100%), each with a worked example at the price now. --}}
<div id="walletConvertSettings" class="settings-section">
    @php
        $n = null;
        try { $n = app(\App\Contracts\CoinRate::class)->current(); } catch (\App\Exceptions\CoinRateUnavailable $e) { $n = null; }
        $rows = [
            \Modules\Wallet\Support\ConvertRates::SELF => ['wallet::wallet.convert_dollar_self', 'usd'],
            \Modules\Wallet\Support\ConvertRates::USER => ['wallet::wallet.convert_dollar_user', 'usd'],
            \Modules\Wallet\Support\ConvertRates::AGENT => ['wallet::wallet.convert_dollar_agent', 'usd'],
            \Modules\Wallet\Support\ConvertRates::DIAMOND => ['wallet::wallet.convert_diamond', 'diamond'],
        ];
    @endphp
    <form id="convertRatesForm" action="#" method="POST" novalidate>
    <x-panel.form-section :title="__('wallet::wallet.convert_title')" :description="__('wallet::wallet.convert_hint', ['n' => $n === null ? '-' : number_format($n)])" icon="fa fa-exchange-alt" :columns="1">
        @foreach ($rows as $destination => [$label, $unit])
            @php $pct = \Modules\Wallet\Support\ConvertRates::percent($destination); @endphp
            <x-panel.field :label="__($label)" for="convert_{{ $destination }}">
                <input class="pnl-input" id="convert_{{ $destination }}" data-destination="{{ $destination }}" data-unit="{{ $unit }}" type="number" min="0.01" max="100" step="0.01" value="{{ $pct }}" dir="ltr">
                <span class="pnl-hint" id="convert_example_{{ $destination }}"></span>
            </x-panel.field>
            @php $switchKey = \Modules\Wallet\Support\ConvertRates::SWITCHES[$destination] ?? null; @endphp
            @if ($switchKey !== null)
                <x-panel.switch-item :id="'convert_switch_' . $destination" :name="$switchKey" :label="__('wallet::wallet.convert_switch_label')" :description="__('wallet::wallet.convert_switch_help')" :checked="(int) (\App\Services\SettingsService::getSettingValue($switchKey) ?? 1) === 1" />
            @endif
        @endforeach
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
    </form>

    <script>
        (function () {
            // the price N and the coins are counted in BigInt: $1 = 50,000,000 coins times a percent passes what a float holds exactly (2^53) from ~9e15
            var n = @json($n === null ? null : (string) $n);
            var inputs = document.querySelectorAll('#walletConvertSettings input[data-destination]');
            var texts = { usd: @json(__('wallet::wallet.convert_example_usd')), diamond: @json(__('wallet::wallet.convert_example_diamond')) };
            function example(input) {
                var target = document.getElementById('convert_example_' + input.dataset.destination);
                var pct = parseFloat(input.value);
                if (!target) { return; }
                if (n === null || !(pct > 0) || pct > 100) { target.textContent = ''; return; }
                var usd = input.dataset.unit === 'usd';
                var base = usd ? 1 : 10000;
                var coins = BigInt(base) * (usd ? BigInt(n) : 1n) * BigInt(Math.round(pct * 100)) / 10000n;
                target.textContent = texts[input.dataset.unit].replace(':base', base.toLocaleString()).replace(':coins', coins.toLocaleString());
            }
            inputs.forEach(function (input) { input.addEventListener('input', function () { example(input); }); example(input); });
            var save = document.getElementById('convertRatesForm');
            if (!save) { return; }
            save.addEventListener('submit', function (event) {
                event.preventDefault();
                var body = new URLSearchParams();
                inputs.forEach(function (input) { if (input.value !== '') { body.set(input.dataset.destination, input.value); } });
                document.querySelectorAll('#walletConvertSettings input[type=checkbox][name]').forEach(function (box) { body.set(box.name, box.checked ? '1' : '0'); });
                fetch(@json(url(config('admin.route.prefix') . '/wallet-settings/convert-rates')), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': LA.token, 'Accept': 'application/json' },
                    body: body
                }).then(function (response) {
                    return response.json().then(function (answer) { return { ok: response.ok, answer: answer }; });
                }).then(function (r) {
                    if (r.ok) { $.admin.toastr.success(@json(__('Settings updated successfully!'))); } else { $.admin.toastr.error(r.answer.message || @json(__('An error occurred while updating!'))); }
                }).catch(function () { $.admin.toastr.error(@json(__('An error occurred while updating!'))); });
            });
        })();
    </script>
</div>
