@php
    // Same shape (all settings
    // rows as key=>value), cached now via SettingsService instead of an
    // uncached raw pluck().
    $settings = (new App\Services\SettingsService())->all();
@endphp
{{-- The charge, withdrawal and coin exchange settings (kit): three tabs, each pane a card or a form section with its save bar. The coin exchange pane saves through the diamond exchange route of the agencies feature: a server without that route has two tabs. --}}
@php
    $exchangeOn = \Illuminate\Support\Facades\Route::has('admin.exchange-coins');
    $panes = $exchangeOn ? ['chargesSettings', 'withSettings', 'coinExchange'] : ['chargesSettings', 'withSettings'];
    $paneNow = in_array(request('tab'), $panes, true) ? request('tab') : 'chargesSettings';
@endphp
<x-panel.tabs :label="__('Charges settings')">
    <x-panel.tab pane="chargesSettings" icon="fas fa-credit-card" :active="$paneNow === 'chargesSettings'">{{ __('Charges settings') }}</x-panel.tab>
    <x-panel.tab pane="withSettings" icon="fas fa-money-bill-wave" :active="$paneNow === 'withSettings'">{{ __('Withdrawal settings') }}</x-panel.tab>
    @if ($exchangeOn)
    <x-panel.tab pane="coinExchange" icon="fas fa-exchange-alt" :active="$paneNow === 'coinExchange'">{{ __('coin exchange') }}</x-panel.tab>
    @endif
</x-panel.tabs>

<div id="chargesSettings" role="tabpanel" @if ($paneNow !== 'chargesSettings') hidden @endif>
    {{-- Region/country dollar prices removed (owner redesign 2026-08-18): regions and countries are charged in COINS only, priced by private
         agreement with the app owner. The user + shipping-agent dollar rates moved to the Wallet settings, Conversion tab (owner 2026-08-19) - the ONE
         source of the conversion rates; nothing reads shipping_coins/user_coins anymore. --}}
    <x-panel.card :title="__('Charges settings')" icon="fas fa-credit-card">
        <x-panel.alert tone="info">
            {{ __('The dollar-to-coin conversion rates are managed from the Wallet settings, Conversion tab.') }}
            <a href="{{ admin_url('wallet-settings?tab=convert') }}">{{ __('Conversion settings') }}</a>
        </x-panel.alert>
    </x-panel.card>
    @if (\Illuminate\Support\Facades\Route::has('admin.charges-settings.agent-switches'))
    <form action="{{ route('admin.charges-settings.agent-switches') }}" method="POST">
        @csrf
        <x-panel.form-section :title="__('Charging agents')" icon="fas fa-truck" :columns="1">
            @foreach ([['charge_agent_to_user', __('Shipping Agency to User'), __('When enabled, shipping agencies across the platform can sell coins to users. To stop a single agency, use the Frozen toggle on its row in the Shipping Agencies page.')], ['charge_agent_to_agent', __('Shipping Agency to Shipping Agency'), __('When enabled, a shipping agency can transfer to another shipping agency.')]] as [$agentKey, $agentTitle, $agentHelp])
                <x-panel.field :label="$agentTitle" for="{{ $agentKey }}" :hint="$agentHelp">
                    <input type="hidden" name="{{ $agentKey }}" value="0">
                    <input type="checkbox" name="{{ $agentKey }}" id="{{ $agentKey }}" value="1" @checked(($settings[$agentKey] ?? 1) == 1)>
                </x-panel.field>
            @endforeach
            <x-panel.field :label="__('paymentgateways::admin.agency_requests.max_pending')" for="agency_topup_max_pending" :hint="__('paymentgateways::admin.agency_requests.max_pending_help')">
                <input type="number" class="pnl-input" name="agency_topup_max_pending" id="agency_topup_max_pending" min="1" max="50" step="1" value="{{ $settings['agency_topup_max_pending'] ?? \Modules\PaymentGateways\Services\AgencyTopupService::DEFAULT_MAX_PENDING }}">
            </x-panel.field>
        </x-panel.form-section>
        <x-panel.save-bar attached :more="false" />
    </form>
    @endif
</div>

<div id="withSettings" role="tabpanel" @if ($paneNow !== 'withSettings') hidden @endif>
    <form action="{{ route('admin.app.settings.update') }}" method="POST" enctype="multipart/form-data" id="targetSettingsForm">
        @csrf
        <x-panel.form-section :title="__('Withdrawal settings')" icon="fas fa-money-bill-wave" :columns="1">
            <x-panel.field :label="__('Reserved minimum (not currently used by any transfer or withdrawal)')" for="limit_daily_withdrawal"
                           :hint="__('Internal user transfers (self/user) use a fixed $1 minimum in code. Shipping-agency transfers use the Min. Shipping Withdrawal setting.')">
                <input type="number" name="limit_daily_withdrawal" id="limit_daily_withdrawal" value="{{ $settings['limit_daily_withdrawal'] ?? 1 }}" class="pnl-input">
            </x-panel.field>
        </x-panel.form-section>
        <x-panel.save-bar attached :more="false" />
    </form>
</div>

@if ($exchangeOn)
<div id="coinExchange" role="tabpanel" @if ($paneNow !== 'coinExchange') hidden @endif>
    <form action="{{ route('admin.exchange-coins') }}" method="POST">
        @csrf
    @php
        $exPairX = (int) ($settings['exchange_min_diamonds'] ?? 0);
        $exPairY = (int) ($settings['exchange_coins_for_min'] ?? 0);
        if ($exPairX < 1 || $exPairY < 1) {
            // Legacy deployments configured only the percentage:
            // prefill with its exact pair form. Scale X until
            // percentage*X/100 lands on a whole coin value so a
            // fractional legacy rate (e.g. 2.5) is not misshown.
            $exLegacyRate = (float) ($settings['exchange_coin_percentage'] ?? 1);
            $exPairX = 100;
            $exPairY = max(1, (int) round($exLegacyRate));
            foreach ([100, 1000, 10000] as $exCandidateX) {
                $exCandidateY = ($exLegacyRate / 100) * $exCandidateX;
                if ($exCandidateY >= 1 && floor($exCandidateY) == $exCandidateY) {
                    $exPairX = $exCandidateX;
                    $exPairY = (int) $exCandidateY;
                    break;
                }
            }
        }
    @endphp
        <x-panel.form-section :title="__('coin exchange')" icon="fas fa-exchange-alt">
            <div class="pnl-form">
                <x-panel.field :label="__('Diamonds amount (minimum exchange)')" for="exchange_pair_x" :hint="__('Users cannot exchange less than this amount of diamonds')" :required="true">
                    <input type="number" name="exchange_min_diamonds" id="exchange_pair_x" min="1" step="1" required value="{{ $exPairX }}" class="pnl-input">
                </x-panel.field>
                <x-panel.field :label="__('Coins given for this amount')" for="exchange_pair_y" :required="true">
                    <input type="number" name="exchange_coins_for_min" id="exchange_pair_y" min="1" step="1" required value="{{ $exPairY }}" class="pnl-input">
                </x-panel.field>
                <p id="exchange_pair_preview" class="pnl-hint"
                   data-template="{{ __('every :x :diamond = :y :coins', ['diamond' => __('Diamond'), 'coins' => __('Coins')]) }}"></p>
                <x-panel.alert tone="warning" id="exchange_pair_warn_ratio" hidden>
                    {{ __('Warning: coins are equal to or more than diamonds — users profit from exchanging') }}
                </x-panel.alert>
                <x-panel.alert tone="danger" id="exchange_pair_warn_exact" hidden
                               data-template="{{ __('This pair has no exact rate and will be rejected. Nearest valid coin values: :values') }}"></x-panel.alert>
            </div>
            <div class="pnl-form">
                <x-panel.field :label="__('Calculator')" for="exchange_calc">
                    <input type="number" id="exchange_calc" class="user_coin_input pnl-input" step="1" placeholder="{{ __('Enter diamond amount') }}">
                    <x-panel.badge tone="accent" class="exp_result" hidden></x-panel.badge>
                    <p class="exp_below_min pnl-error" role="alert" hidden data-template="{{ __('minimum exchange is :min diamonds') }}"></p>
                </x-panel.field>
            </div>
        </x-panel.form-section>
        <x-panel.save-bar attached :more="false" />
    </form>
</div>

<script>
    // Coin exchange pair: live preview, warnings and calculator.
    panelReady(function () {
        const xInput = document.getElementById('exchange_pair_x');
        const yInput = document.getElementById('exchange_pair_y');
        const preview = document.getElementById('exchange_pair_preview');
        const warnRatio = document.getElementById('exchange_pair_warn_ratio');
        const warnExact = document.getElementById('exchange_pair_warn_exact');
        const diamondInput = document.querySelector('.user_coin_input');
        const resultSpan = document.querySelector('.exp_result');
        const belowMin = document.querySelector('.exp_below_min');
        if (!xInput || !yInput || !preview || !resultSpan) return;

        // Whole numbers are BigInt: a coin figure past 2^53 (9,007,199,254,740,992) would lose its last digits in a JS number (owner rule 2026-11-16: 9e15).
        function whole(value) {
            const text = String(value).trim();
            return /^[0-9]{1,18}$/.test(text) ? BigInt(text) : 0n;
        }

        function pair() {
            return { x: whole(xInput.value), y: whole(yInput.value) };
        }

        // Mirrors ExchangePairHelper::equivalentPercentage - the pair is valid
        // only when an exact integer percentage reproduces Y at X diamonds.
        function exactPercentage(x, y) {
            if (x < 1n || y < 1n) return null;
            if ((100n * y) % x !== 0n) return null;
            const p = (100n * y) / x;
            if ((p * x) / 100n !== y) return null;
            return p;
        }

        function gcd(a, b) { while (b) { [a, b] = [b, a % b]; } return a; }

        function nearestValid(x, y) {
            const step = x / gcd(100n, x);
            let low = null, high = null;
            let c = (y / step) * step;
            for (let i = 0; i < 1000 && c >= step; i++, c -= step) {
                if (c < y && exactPercentage(x, c) !== null) { low = c; break; }
            }
            c = (y / step) * step + step;
            for (let i = 0; i < 1000; i++, c += step) {
                if (c > y && exactPercentage(x, c) !== null) { high = c; break; }
            }
            return [low, high].filter(v => v !== null);
        }

        function updatePair() {
            const { x, y } = pair();
            if (x > 0n && y > 0n) {
                preview.innerText = preview.getAttribute('data-template')
                    .replace(':x', x.toString()).replace(':y', y.toString());
                warnRatio.hidden = !(y >= x);
                if (exactPercentage(x, y) === null) {
                    warnExact.innerText = warnExact.getAttribute('data-template')
                        .replace(':values', nearestValid(x, y).join(' / ') || '-');
                    warnExact.hidden = false;
                } else {
                    warnExact.hidden = true;
                }
            } else {
                preview.innerText = '';
                warnRatio.hidden = true;
                warnExact.hidden = true;
            }
            calculateExchange();
        }

        function calculateExchange() {
            if (!diamondInput) return;
            const { x, y } = pair();
            const diamonds = whole(diamondInput.value);
            resultSpan.textContent = '';
            resultSpan.hidden = true;
            if (belowMin) belowMin.hidden = true;
            if (x < 1n || y < 1n || diamonds < 1n) return;
            if (diamonds < x) {
                if (belowMin) {
                    belowMin.innerText = belowMin.getAttribute('data-template').replace(':min', x.toString());
                    belowMin.hidden = false;
                }
                return;
            }
            // The server only accepts amounts producing a whole coin value
            // ('you should exchange number of diamond'), so mirror that here.
            if ((diamonds * y) % x !== 0n) {
                if (belowMin) {
                    belowMin.innerText = '{{ __('you should exchange number of diamond') }}';
                    belowMin.hidden = false;
                }
                return;
            }
            const coins = (diamonds * y) / x;
            resultSpan.textContent = coins.toString() + ' {{ __('Coins') }}';
            resultSpan.hidden = false;
        }

        xInput.addEventListener('input', updatePair);
        yInput.addEventListener('input', updatePair);
        if (diamondInput) diamondInput.addEventListener('input', calculateExchange);
        updatePair();
    });
</script>
@endif
