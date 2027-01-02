{{-- The target page's measuring tabs (moved here from the agency settings page): the period, the achieved day, the weights and the excess diamonds (there is no rate tab: one price, the coin's). Each form posts to the writer it always posted to; the writer checks its own permission and
     answers back() to this tab. Variables come from AgencyTargetSettingsController::measureSettings(). --}}
@if (isset($sections['target_period']))
    <div id="target_period" role="tabpanel" {{ ($openSection !== 'target_period') ? 'hidden' : '' }}>
        <form method="POST" action="{{ $updateUrl }}" class="pnl-form">
            @csrf
            <x-panel.form-section :title="__('agency_target_period_label')" icon="fa fa-calendar" columns="1">
                <x-panel.field :label="__('agency_target_period_label')" for="agency_target_period">
                    <div class="pnl-selectwrap"><select id="agency_target_period" name="agency_target_period" class="pnl-select">
                        <option value="daily" @selected($agencyTargetPeriod === 'daily')>{{ __('Daily') }}</option>
                        <option value="weekly" @selected($agencyTargetPeriod === 'weekly')>{{ __('Weekly') }}</option>
                        <option value="fifteen_days" @selected($agencyTargetPeriod === 'fifteen_days')>{{ __('Every 15 Days') }}</option>
                        <option value="monthly" @selected($agencyTargetPeriod === 'monthly')>{{ __('Monthly') }}</option>
                    </select></div>
                </x-panel.field>
                {{-- the days a level may ask for are bounded by the window, so this changes what the levels accept --}}
                <x-panel.alert><b>{{ __('agency_target_period_max_days_title') }}</b><br>{{ __('agency_target_period_max_days_note', ['days' => $agencyTargetPeriodMaxDays[$agencyTargetPeriod] ?? 30]) }}</x-panel.alert>
            </x-panel.form-section>
            <x-panel.save-bar :more="false" attached />
        </form>
    </div>
@endif

<div id="user_days" role="tabpanel" {{ ($openSection !== 'user_days') ? 'hidden' : '' }}>
    <form id="user-days-form" action="{{ $updateUrl }}" method="POST" class="pnl-form">
        @csrf
        <x-panel.form-section :title="__('Achieved Day Calculation')" :description="__('achieved_day_calculation_help')" icon="fa fa-calendar-check-o" columns="1">
            @if ($formErrors)
                <x-panel.alert tone="danger">{{ $formErrors }}</x-panel.alert>
            @endif
            {{-- the hours on a mic, in any voice room, in one sitting or several, that count a day; twelve at most (the writer refuses more) --}}
            <x-panel.field :label="__('hours_required_for_achieved_day')" for="hours_days" :hint="__('hours_required_for_achieved_day_hint', ['max' => \Modules\AgencyApp\Support\AchievedDay::MAX_HOURS])">
                <input type="number" id="hours_days" name="hours_days" value="{{ $hoursDays }}" min="0.25" max="{{ \Modules\AgencyApp\Support\AchievedDay::MAX_HOURS }}" step="0.25" required class="pnl-input">
            </x-panel.field>
        </x-panel.form-section>
        <x-panel.save-bar :more="false" attached />
    </form>
</div>

<div id="PercentageTarget" role="tabpanel" {{ ($openSection !== 'PercentageTarget') ? 'hidden' : '' }}>
    <form id="target-percentage-form" action="{{ route('admin.target-percentage') }}" method="POST" class="pnl-form">
        @csrf
        <x-panel.form-section :title="__('Percentage target')" :description="__('target_percentage_weights_help')" icon="fa fa-percent" columns="1">
            @if ($formErrors)
                <x-panel.alert tone="danger">{{ $formErrors }}</x-panel.alert>
            @endif
            <x-panel.field :label="__('Hours') . ' (%)'" for="percentage_hours"><input type="number" id="percentage_hours" name="hours" value="{{ $weights['hours'] }}" class="pnl-input"></x-panel.field>
            <x-panel.field :label="__('Days') . ' (%)'" for="percentage_days"><input type="number" id="percentage_days" name="days" value="{{ $weights['days'] }}" class="pnl-input"></x-panel.field>
            <x-panel.field :label="__('Diamonds') . ' (%)'" for="percentage_diamonds"><input type="number" id="percentage_diamonds" name="diamonds" value="{{ $weights['diamonds'] }}" class="pnl-input"></x-panel.field>
            <x-panel.alert id="total-bar">{{ __('Total') }}: <b id="total-value" dir="ltr">0%</b></x-panel.alert>
        </x-panel.form-section>
        <x-panel.save-bar :more="false" attached />
    </form>
</div>

<div id="remaining_diamonds" role="tabpanel" {{ ($openSection !== 'remaining_diamonds') ? 'hidden' : '' }}>
    <form method="POST" action="{{ $updateUrl }}" class="pnl-form">
        @csrf
        <x-panel.form-section :title="__('excess_diamonds_over_target')" :description="__('excess_diamonds_help')" icon="fa fa-diamond" columns="1">
            <x-panel.button icon="fa fa-history" :href="admin_url('remaining-diamonds')">{{ __('History') }}</x-panel.button>
            <input type="hidden" name="remaining_diamonds_action" value="0">
            <x-panel.switch-item id="remaining_diamonds_action" name="remaining_diamonds_action" :label="__('excess_diamonds_enable_label')" :checked="(bool) $remainingDiamondsAction" />
            <x-panel.field :label="__('excess_diamonds_mode_label')" for="remaining_diamonds_mode">
                {{-- three ways, none lost - the app's profit, the host's coins at the user-diamond price, or carried into the next period --}}
                <div class="pnl-selectwrap"><select name="remaining_diamonds" id="remaining_diamonds_mode" class="pnl-select">
                    <option value="nothing" @selected($remainingDiamonds == 'nothing')>{{ __('excess_diamonds_mode_profit') }}</option>
                    <option value="coins" @selected($remainingDiamonds == 'coins')>{{ __('excess_diamonds_mode_coins') }}</option>
                    <option value="diamonds" @selected($remainingDiamonds == 'diamonds')>{{ __('excess_diamonds_mode_diamonds') }}</option>
                </select></div>
            </x-panel.field>
            <x-panel.alert>{{ __('excess_diamonds_disabled_hint') }}</x-panel.alert>
        </x-panel.form-section>
        <x-panel.save-bar :more="false" attached />
    </form>
</div>

<script>
    panelReady(function () {
        var percentForm = document.getElementById('target-percentage-form');
        if (!percentForm) return;
        var weights = ['hours', 'days', 'diamonds'];
        var weightTotal = function () {
            return weights.reduce(function (sum, name) { return sum + (parseFloat(percentForm.elements[name].value) || 0); }, 0);
        };
        var updateTotal = function () {
            var total = weightTotal();
            var bar = document.getElementById('total-bar');
            document.getElementById('total-value').textContent = total + '%';
            bar.classList.toggle('pnl-alert--success', total === 100);
            bar.classList.toggle('pnl-alert--danger', total > 0 && total !== 100);
        };
        percentForm.addEventListener('input', updateTotal);
        updateTotal();
        percentForm.addEventListener('submit', function (e) {
            if (weightTotal() === 100) return;
            e.preventDefault();
            window.adminToast({ type: 'error', title: @json(__('Warning')), message: @json(__('total_percentage_must_be_100')) });
        });
    });
</script>
