<div id="walletSettings" class="settings-section">

    <x-panel.card :title="__('Wallet')" :subtitle="__('wallet::dashboard.frazeCharge')" icon="fas fa-wallet">
        <x-panel.switch-item id="walletFreezeAll" :label="__('wallet::dashboard.frazeCharge')" :checked="(int) (\App\Helpers\Common::getSettingValue('stop_charge') ?? 0) === 1" />
    </x-panel.card>

    {{-- the currency pictures: the single image the app shows wherever a coin / a user diamond amount appears (saved by the settings page; a save mirrors it to the paths the API reads) --}}
    <form action="{{ route('admin.app.settings.update') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <x-panel.form-section :title="__('Coin Image (currency):')" icon="fa fa-coins">
            <x-panel.file-field name="coin_image" id="coin_image" :label="__('Coin Image (currency):')" image :files="empty(\App\Helpers\Common::getSettingValue('coin_image')) ? [] : [getImagePath(\App\Helpers\Common::getSettingValue('coin_image'))]" />
        </x-panel.form-section>
        <x-panel.form-section :title="__('wallet::wallet.user_diamond_image')" icon="fa fa-gem">
            <x-panel.file-field name="user_diamond_image" id="user_diamond_image" :label="__('wallet::wallet.user_diamond_image')" image :files="empty(\App\Helpers\Common::getSettingValue('user_diamond_image')) ? [] : [getImagePath(\App\Helpers\Common::getSettingValue('user_diamond_image'))]" />
        </x-panel.form-section>
        <x-panel.save-bar attached :more="false" />
    </form>



    {{-- the one price of the coin: coins per 1 USD, typed twice, with its history (lowering it is allowed and only warned about) --}}
    <form id="coinRateForm" action="#" method="POST" novalidate>
    <x-panel.form-section :title="__('wallet::wallet.coin_rate_title')" :description="__('wallet::wallet.coin_rate_hint')" icon="fa fa-coins" :columns="1">
        @php $coinRateNow = null; try { $coinRateNow = app(\App\Contracts\CoinRate::class)->current(); } catch (\App\Exceptions\CoinRateUnavailable $e) { $coinRateNow = null; } @endphp
        <x-panel.field :label="__('wallet::wallet.coin_rate_field')" for="coin_rate">
            <input class="pnl-input" id="coin_rate" type="number" min="1" max="{{ \Modules\Wallet\Support\CoinRate::MAX }}" step="1" value="{{ $coinRateNow }}" dir="ltr">
        </x-panel.field>
        <x-panel.field :label="__('wallet::wallet.coin_rate_confirm_field')" for="coin_rate_confirm">
            <input class="pnl-input" id="coin_rate_confirm" type="number" min="1" step="1" value="" dir="ltr" autocomplete="off">
        </x-panel.field>
        <div id="coinRateWarning" class="pnl-hint" role="alert"></div>
        <div>
        <h4 class="pnl-label">{{ __('wallet::wallet.coin_rate_history') }}</h4>
        <ul class="pnl-hint">
            @foreach (\Modules\Wallet\Support\CoinRate::history(5) as $h)
                <li><bdi dir="ltr">{{ $h->created_at }}: {{ number_format((int) $h->previous_rate) }} → {{ number_format((int) $h->rate) }}</bdi></li>
            @endforeach
        </ul>
        </div>
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
    </form>

    <script>
        @include('wallet::partials.switch-post', ['switchId' => 'walletFreezeAll', 'switchUrl' => url(config('admin.route.prefix') . '/wallet-settings/freeze'), 'switchKey' => 'stop_charge'])
        (function () {
            var save = document.getElementById('coinRateForm');
            var field = document.getElementById('coin_rate');
            var confirmField = document.getElementById('coin_rate_confirm');
            var warning = document.getElementById('coinRateWarning');
            if (!save || !field || !confirmField) { return; }
            save.addEventListener('submit', function (event) {
                event.preventDefault();
                var body = new URLSearchParams();
                body.set('coin_rate', field.value);
                body.set('coin_rate_confirm', confirmField.value);
                fetch(@json(url(config('admin.route.prefix') . '/wallet-settings/coin-rate')), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': LA.token, 'Accept': 'application/json' },
                    body: body
                }).then(function (response) {
                    return response.json().then(function (answer) { return { ok: response.ok, answer: answer }; });
                }).then(function (r) {
                    warning.textContent = (r.ok && r.answer.warning) ? r.answer.warning : '';
                    if (r.ok) { $.admin.toastr.success(@json(__('Settings updated successfully!'))); } else { $.admin.toastr.error(r.answer.message || @json(__('An error occurred while updating!'))); }
                }).catch(function () { $.admin.toastr.error(@json(__('An error occurred while updating!'))); });
            });
        })();
    </script>
</div>
