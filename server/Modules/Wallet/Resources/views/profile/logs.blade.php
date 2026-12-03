{{-- The "wallet transactions" tab of the user profile (admin/users/{id}?tab=wallet_logs), on the panel kit: x-panel.table, x-panel.badge,
     x-panel.field, x-panel.empty. $user, $walletLogs (paginator of WalletLog). --}}
@php
    $hasLogs = $walletLogs && $walletLogs->count();
    $columns = [__('Type'), __('Amount'), __('amount before'), __('amount after'), __('Created at')];
    $tabUrl = url('admin/users/' . $user->id . '?tab=wallet_logs');
@endphp
<div class="tab-content active show" id="wallet-logs-tab">
    @if (\Encore\Admin\Facades\Admin::user()?->can('*') || \Encore\Admin\Facades\Admin::user()?->can('wallet.deduct-user-balance'))
        @php
            // one handler for every control of the form, written into each attribute: the tab can arrive by script (innerHTML), where a <script> of this view would not run
            $check = <<<'JS'
(function(f){var b=JSON.parse(f.dataset.balances),u=f.elements.unit.value,a=f.elements.amount.value.trim(),r=f.elements.reason.value.trim(),q=function(i){return document.getElementById(i)},ok=(u==='dollars'?/^\d+(\.\d{1,2})?$/:/^\d+$/).test(a)&&parseFloat(a)>0,cur=b[u],after=ok?(u==='dollars'?Math.round((cur-parseFloat(a))*100)/100:cur-parseFloat(a)):null,over=ok&&after<0,fmt=function(n){return Number(n).toLocaleString('en-US',{maximumFractionDigits:2})};q('deduct-unit-label').textContent=f.dataset['u'+u];q('deduct-now').textContent=fmt(cur);q('deduct-after').textContent=after===null?'—':fmt(after);q('deduct-after-row').className='deduct-line'+(over?' is-bad':'');q('deduct-amount-err').hidden=!(a!==''&&(!ok||over));q('deduct-amount-msg').textContent=over?f.dataset.errOver:f.dataset.errNumber;q('deduct-amount').parentNode.parentNode.classList.toggle('is-error',a!==''&&(!ok||over));q('deduct-reason-err').hidden=!(r!==''&&r.length<10);q('deduct-reason').parentNode.classList.toggle('is-error',r!==''&&r.length<10);var big=ok&&parseFloat(a)>Number(u==='dollars'?f.dataset.confirmAboveUsd:f.dataset.confirmAbove),c=f.elements.confirm_amount.value.trim();q('deduct-confirm-wrap').hidden=!big;q('deduct-confirm-wrap').classList.toggle('is-error',big&&c!==''&&c!==a);q('deduct-confirm-err').hidden=!(big&&c!==''&&c!==a);q('deduct-confirm-amount').textContent=big?fmt(parseFloat(a)):'';q('deduct-submit').disabled=!(ok&&!over&&r.length>=10&&(!big||c===a))})(this.form)
JS;
            $check = trim(preg_replace('/\s+/', ' ', $check));
            $balances = [
                'coins' => (int) ($deductBalances['coins'] ?? 0),
                'diamonds' => (int) ($deductBalances['diamonds'] ?? 0),
                'dollars' => (float) ($deductBalances['dollars'] ?? 0),
                'points' => (int) ($deductBalances['points'] ?? 0),
            ];
            // one key per opening of the dialog: two presses of the same opening are one deduction, a new opening is a new one
            $newKey = "document.getElementById('deduct-key').value=(window.crypto&&crypto.randomUUID)?crypto.randomUUID():'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,function(c){var r=Math.random()*16|0;return(c=='x'?r:(r&3|8)).toString(16)})";
        @endphp
        <div class="pnl-toolbar">
            <x-panel.button variant="danger" icon="fa fa-minus-circle" data-modal="deduct-balance" id="deduct-open" onclick="{{ $newKey }}">{{ __('wallet::wallet.deduct_button') }}</x-panel.button>
        </div>
        <x-panel.modal id="deduct-balance" :title="__('wallet::wallet.deduct_title')" size="sm">
            <form method="POST" action="{{ url('admin/users/' . $user->id . '/deduct-balance') }}" id="deduct-balance-form" class="pnl-form pnl-form--fields" autocomplete="off"
                data-balances="{{ json_encode($balances) }}" data-confirm-above="{{ \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::MAX_COINS }}" data-confirm-above-usd="{{ \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::USD_CONFIRM_ABOVE }}" data-ucoins="{{ __('wallet::admin.coins_unit') }}" data-udiamonds="{{ __('wallet::admin.diamonds_unit') }}" data-udollars="$" data-upoints="{{ __('wallet::wallet.deduct_unit_points') }}"
                data-err-over="{{ __('wallet::wallet.deduct_not_enough') }}" data-err-number="{{ __('wallet::wallet.deduct_amount_invalid') }}">
                @csrf
                <input type="hidden" name="key" id="deduct-key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <p class="pnl-hint">{{ __('wallet::wallet.deduct_help') }}</p>
                <x-panel.field :label="__('wallet::wallet.deduct_unit')" for="deduct-unit">
                    <div class="pnl-selectwrap">
                        <select id="deduct-unit" class="pnl-select" name="unit" required onchange="{{ $check }}">
                            @foreach (\Modules\Wallet\Admin\Controllers\DeductBalanceController::UNITS as $unit)
                                <option value="{{ $unit }}">{{ __('wallet::wallet.deduct_unit_' . $unit) }}</option>
                            @endforeach
                        </select>
                    </div>
                </x-panel.field>
                <x-panel.field :label="__('wallet::wallet.deduct_amount')" for="deduct-amount" :required="true">
                    <div class="pnl-group">
                        <input type="text" inputmode="decimal" id="deduct-amount" name="amount" class="pnl-input" dir="ltr" required autocomplete="off" oninput="{{ $check }}">
                        <span class="pnl-addon pnl-addon--end" id="deduct-unit-label">{{ __('wallet::admin.coins_unit') }}</span>
                    </div>
                    <div id="deduct-amount-err" hidden><span class="pnl-error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i><span id="deduct-amount-msg"></span></span></div>
                </x-panel.field>
                <div id="deduct-after-row" class="deduct-line">
                    <span class="pnl-hint">{{ __('wallet::wallet.deduct_current') }} <b dir="ltr" id="deduct-now">{{ number_format($balances['coins']) }}</b></span>
                    <span class="pnl-hint">{{ __('wallet::wallet.deduct_after') }} <b dir="ltr" id="deduct-after">—</b></span>
                </div>
                <x-panel.field :label="__('wallet::wallet.deduct_reason')" for="deduct-reason" :required="true" :hint="__('wallet::wallet.deduct_reason_hint')">
                    <textarea class="pnl-textarea" id="deduct-reason" name="reason" maxlength="255" required oninput="{{ $check }}"></textarea>
                    <div id="deduct-reason-err" hidden><span class="pnl-error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ __('wallet::wallet.deduct_reason_short') }}</span></div>
                </x-panel.field>
                <x-panel.field :label="__('wallet::wallet.deduct_confirm')" for="deduct-confirm" id="deduct-confirm-wrap" hidden :hint="__('wallet::wallet.deduct_confirm_hint')">
                    <p class="pnl-hint"><b dir="ltr" id="deduct-confirm-amount"></b></p>
                    <input type="text" inputmode="decimal" id="deduct-confirm" name="confirm_amount" class="pnl-input" dir="ltr" autocomplete="off" oninput="{{ $check }}">
                    <div id="deduct-confirm-err" hidden><span class="pnl-error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ __('wallet::wallet.deduct_confirm_mismatch') }}</span></div>
                </x-panel.field>
            </form>
            <x-slot:foot>
                <x-panel.button type="button" data-modal-close>{{ __('Cancel') }}</x-panel.button>
                <x-panel.button variant="danger" type="submit" form="deduct-balance-form" id="deduct-submit" disabled>{{ __('wallet::wallet.deduct_submit') }}</x-panel.button>
            </x-slot:foot>
        </x-panel.modal>
    @endif
    <form method="GET" action="{{ url('admin/users/' . $user->id) }}" class="pnl-toolbar">
        <input type="hidden" name="tab" value="wallet_logs">
        <x-panel.field :label="__('year')" for="wl-year">
            <div class="pnl-selectwrap">
                <select id="wl-year" class="pnl-select" name="year">
                    <option value="">{{ __('Select Year') }}</option>
                    @for ($y = now()->year; $y >= now()->year - 5; $y--)
                        <option value="{{ $y }}" @selected(request('year') == $y)>{{ $y }}</option>
                    @endfor
                </select>
            </div>
        </x-panel.field>
        <x-panel.field :label="__('month')" for="wl-month">
            <div class="pnl-selectwrap">
                <select id="wl-month" class="pnl-select" name="month">
                    <option value="">{{ __('Select Month') }}</option>
                    @for ($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected(request('month') == $m)>{{ $m }} - {{ \Carbon\Carbon::create()->month($m)->translatedFormat('F') }}</option>
                    @endfor
                </select>
            </div>
        </x-panel.field>
        <x-panel.button variant="primary" type="submit" icon="fa fa-search">{{ __('Search') }}</x-panel.button>
        <x-panel.button :href="$tabUrl" icon="fa fa-undo">{{ __('Reset') }}</x-panel.button>
    </form>

    <x-panel.table :title="__('wallet-transactions')">
        @if ($hasLogs)
            <x-slot:actions>
                <x-panel.badge tone="accent">{{ $walletLogs->total() }} {{ __('total') }}</x-panel.badge>
            </x-slot:actions>
            <table class="pnl-table" id="walletLogs">
                <thead>
                    <tr>
                        <th>#</th>
                        @foreach ($columns as $column)
                            <th>{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($walletLogs as $index => $log)
                        <tr>
                            <td data-label="#"><span class="pnl-num">{{ $walletLogs->firstItem() + $index }}</span></td>
                            <td data-label="{{ $columns[0] }}"><x-panel.badge tone="success">{{ __('wallet::wallet.' . $log->operation) }}</x-panel.badge></td>
                            <td data-label="{{ $columns[1] }}">
                                <x-panel.badge :tone="$log->amount < 0 ? 'danger' : 'success'"><i class="fa {{ $log->amount < 0 ? 'fa-arrow-down' : 'fa-arrow-up' }}" aria-hidden="true"></i><span class="pnl-num">{{ number_format($log->amount, 2) }}</span></x-panel.badge>
                            </td>
                            <td data-label="{{ $columns[2] }}"><span class="pnl-num">{{ number_format($log->before_amount, 2) }}</span></td>
                            <td data-label="{{ $columns[3] }}"><x-panel.badge tone="info"><span class="pnl-num">{{ number_format($log->after_amount, 2) }}</span></x-panel.badge></td>
                            <td data-label="{{ $columns[4] }}"><span class="pnl-ltr">{{ $log->created_at }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-slot:foot>
                {{ $walletLogs->appends(['tab' => 'wallet_logs', 'wallet_logs_page' => $walletLogs->currentPage()])->links('vendor.pagination.default') }}
            </x-slot:foot>
        @else
            <x-panel.empty icon="fa fa-receipt" :title="__('No wallet transactions found')" />
        @endif
    </x-panel.table>
</div>
