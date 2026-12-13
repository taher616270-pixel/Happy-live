@php
    // the charge agency's coin wallet, its sent / received totals and the export are the platform admin's page only: a portal draws none of them
    // (owner 2026-11-05; the includer says which page this is, a missing flag is a portal)
    $showsMoney = (bool) ($showsMoney ?? false);
    // every tab is a list of the agency's charges or purchases, each row an amount: a portal has none of them (Karam's crawl 11-12, A9)
    $tabs = [];
    if ($showsMoney) {
        $tabs = ['charges' => ['fa fa-paper-plane', __('Sent Transactions')], 'resived' => ['fa fa-inbox', __('Received Transactions')]];
        if ($withCoinLogs) {
            $tabs['coinsLog'] = ['fa fa-coins', __('Coins Logs')];
        }
    }
    $requestedTab = (string) request('tab', 'charges');
    $activeTab = array_key_exists($requestedTab, $tabs) ? $requestedTab : ($tabs === [] ? null : 'charges');

    $hasOwner = ! empty($agency?->owner);
    // the coin picture the admin set (the wallet's): no wallet, no picture
    $coin = \App\Support\FeatureCalls::call('wallet.coin_image_url', null);
    $shown = fn ($page) => $page instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $page->count() > 0;
    // a filtered list holds one party in every row: its name is what the picker starts with
    $partyName = fn ($info, $id) => ($info['name'] ?? null) ?: (string) $id;
@endphp

<x-panel.profile-header variant="square" :title="$agency?->name ?? ''" :avatar="getImagePath($agency->img) ?: asset('images/icon-agency.jpg')"
    :meta="[['fa fa-hashtag', __('ID') . ': ' . $agency->id, true], ['fa fa-phone', __('Phone') . ': ' . ($agency->phone ?? 'N/A'), true]]">
    <x-slot:actions>
        @if ($showsMoney)
        <x-panel.button icon="fa fa-file-excel-o" :href="$exportUrl" target="_blank" rel="noopener">{{ __('Export to Excel') }}</x-panel.button>
        @endif
        <x-panel.button variant="ghost" icon="fa fa-arrow-left" :href="$backUrl">{{ __('Go Back') }}</x-panel.button>
    </x-slot:actions>
</x-panel.profile-header>

@if (! empty($agency->notice))
    <x-panel.alert>{{ $agency->notice }}</x-panel.alert>
@endif

@if ($showsMoney)
<x-panel.stat-grid>
    <x-panel.stat-card :label="__('coin shipping agency wallet')" :value="numToString($agency->coins ?? 0)" :image="$coin" tone="accent" :hint="__('Balance')" />
    <x-panel.stat-card :label="__('Sent Balance')" :value="numToString($totalSend ?? 0)" icon="fa fa-paper-plane" tone="info" />
    <x-panel.stat-card :label="__('Received Balance')" :value="numToString($totalReceive ?? 0)" icon="fa fa-inbox" tone="success" />
</x-panel.stat-grid>
@endif

@if ($hasOwner)
    <x-panel.card icon="fa fa-crown" :title="__('Owner')" variant="interactive" :href="$ownerUrl">
        {!! \Modules\AgencyApp\Admin\Support\GridCells::person($agency->owner->name ?? 'N/A', 'UID: ' . ($agency->owner->uid ?? 'N/A'), null, getImagePath(\App\Support\Avatar::of($agency->owner))) !!}
    </x-panel.card>
@endif

@if ($tabs !== [])
<x-panel.tabs :label="__('Agency')">
    @foreach ($tabs as $key => [$icon, $label])
        <x-panel.tab :href="'?tab=' . $key" :icon="$icon" :active="$activeTab === $key">{{ $label }}</x-panel.tab>
    @endforeach
</x-panel.tabs>
@endif

@if ($activeTab === 'charges')
    @php $first = $shown($charges) ? \Modules\Wallet\Services\Charges\ChargePartyPresenter::getReceiverInfo($charges->first()) : null; @endphp
    <x-panel.table :title="__('Sent Transactions')" mobile="stack">
        <x-slot:toolbar>
            <form action="" method="GET" class="pnl-toolbar__form" pjax-container>
                <input type="hidden" name="tab" value="charges">
                <div class="pnl-selectwrap"><select id="receiver-type" name="filter_by" class="pnl-select" aria-label="{{ __('Select type') }}">
                    <option value="">{{ __('Select type') }}</option>
                    <option value="user" @selected(request('filter_by') == 'user')>{{ __('Users') }}</option>
                    <option value="agency" @selected(request('filter_by') == 'agency')>{{ __('Agencies') }}</option>
                </select></div>
                <x-panel.remote-select id="receiver-id" name="filter_id" :url="route('search.charges')" :from="['type' => '#receiver-type']" :min="1" :placeholder="__('Search')"
                    :selected="request('filter_id') ? [request('filter_id'), $partyName($first, request('filter_id'))] : null" />
                <x-panel.button type="submit" icon="fa fa-search">{{ __('Search') }}</x-panel.button>
                <x-panel.button variant="ghost" icon="fa fa-undo" href="?tab=charges">{{ __('Reset') }}</x-panel.button>
            </form>
        </x-slot:toolbar>
        @if ($shown($charges))
            <table class="pnl-table">
                <thead><tr><th scope="col">#</th><th scope="col">{{ __('id') }}</th><th scope="col">{{ __('receiver') }}</th><th scope="col">{{ __('Amount') }}</th><th scope="col">{{ __('coins') }}</th><th scope="col">{{ __('Date') }}</th></tr></thead>
                <tbody>
                @foreach ($charges as $index => $charge)
                    @php $receiver = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getReceiverInfo($charge); @endphp
                    <tr>
                        <td data-label="#"><bdi dir="ltr">{{ $charges->firstItem() + $index }}</bdi></td>
                        <td data-label="{{ __('id') }}"><bdi dir="ltr">{{ $charge->id }}</bdi></td>
                        <td class="cell-user" data-label="{{ __('receiver') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($receiver['name'] ?? '-', 'UID: ' . ($receiver['uid'] ?? '-'), $receiver['url'] ?? null, getImagePath($receiver['image'] ?? null)) !!}</td>
                        <td data-label="{{ __('Amount') }}"><x-panel.badge tone="success">{{ $charge->usd !== null ? '$' . number_format($charge->usd, 2) : 0 }}</x-panel.badge></td>
                        <td data-label="{{ __('coins') }}"><x-panel.badge tone="warning">@if ($coin)<img src="{{ $coin }}" alt="" width="14" height="14"> @endif{{ number_format($charge->amount ?? 0) }}</x-panel.badge></td>
                        <td data-label="{{ __('Date') }}"><bdi dir="ltr">{{ $charge->created_at }}</bdi></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <x-slot:foot><x-panel.pagination :paginator="$charges->withQueryString()" /></x-slot:foot>
        @else
            <x-panel.empty icon="fa fa-paper-plane">{{ __('No data available') }}</x-panel.empty>
        @endif
    </x-panel.table>
@endif

@if ($activeTab === 'resived')
    @php $first = $shown($resiveds) ? \Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($resiveds->first()) : null; @endphp
    <x-panel.table :title="__('Received Transactions')" mobile="stack">
        <x-slot:toolbar>
            <form action="" method="GET" class="pnl-toolbar__form" pjax-container>
                <input type="hidden" name="tab" value="resived">
                <div class="pnl-selectwrap"><select id="sender-type" name="sender_type" class="pnl-select" aria-label="{{ __('Select type') }}">
                    <option value="">{{ __('Select type') }}</option>
                    @foreach (['user' => __('Users'), 'host_agency' => __('Agencies'), 'agency' => __('Shipping Agencies'), 'bd' => __('BD'), 'dash' => __('admins')] as $type => $typeLabel)
                        <option value="{{ $type }}" @selected(request('sender_type') == $type)>{{ $typeLabel }}</option>
                    @endforeach
                </select></div>
                <x-panel.remote-select id="sender-id" name="sender_id" :url="route('search.charges')" :from="['type' => '#sender-type']" :min="1" :placeholder="__('Search')"
                    :selected="request('sender_id') ? [request('sender_id'), $partyName($first, request('sender_id'))] : null" />
                <x-panel.button type="submit" icon="fa fa-search">{{ __('Search') }}</x-panel.button>
                <x-panel.button variant="ghost" icon="fa fa-undo" href="?tab=resived">{{ __('Reset') }}</x-panel.button>
            </form>
        </x-slot:toolbar>
        @if ($shown($resiveds))
            <table class="pnl-table">
                <thead><tr><th scope="col">#</th><th scope="col">{{ __('id') }}</th><th scope="col">{{ __('Sender') }}</th><th scope="col">{{ __('Amount') }}</th><th scope="col">{{ __('coins') }}</th><th scope="col">{{ __('Date') }}</th></tr></thead>
                <tbody>
                @foreach ($resiveds as $index => $res)
                    @php $sender = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($res); @endphp
                    <tr>
                        <td data-label="#"><bdi dir="ltr">{{ $resiveds->firstItem() + $index }}</bdi></td>
                        <td data-label="{{ __('id') }}"><bdi dir="ltr">{{ $res->id }}</bdi></td>
                        <td class="cell-user" data-label="{{ __('Sender') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($sender['name'] ?? '-', 'UID: ' . ($sender['uid'] ?? '-'), $linkSenders ? ($sender['url'] ?? null) : null, getImagePath($sender['image'] ?? null)) !!}</td>
                        <td data-label="{{ __('Amount') }}"><x-panel.badge tone="success">{{ $res->usd !== null ? '$' . number_format($res->usd, 2) : 0 }}</x-panel.badge></td>
                        <td data-label="{{ __('coins') }}"><x-panel.badge tone="warning">@if ($coin)<img src="{{ $coin }}" alt="" width="14" height="14"> @endif{{ number_format($res->amount ?? 0) }}</x-panel.badge></td>
                        <td data-label="{{ __('Date') }}"><bdi dir="ltr">{{ $res->created_at }}</bdi></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <x-slot:foot><x-panel.pagination :paginator="$resiveds->withQueryString()" /></x-slot:foot>
        @else
            <x-panel.empty icon="fa fa-inbox">{{ __('No received charges found.') }}</x-panel.empty>
        @endif
    </x-panel.table>
@endif

@if ($activeTab === 'coinsLog')
    <x-panel.table :title="__('Coins Logs')" mobile="stack">
        @if ($shown($coinLogs))
            <table class="pnl-table">
                <thead><tr>
                    <th scope="col">#</th><th scope="col">{{ __('ID') }}</th><th scope="col">{{ __('Owner') }}</th><th scope="col">{{ __('usd') }}</th><th scope="col">{{ __('obtained coins') }}</th>
                    <th scope="col">{{ __('payment method') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Transaction Ref') }}</th><th scope="col">{{ __('Date') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($coinLogs as $index => $log)
                    @php
                        $ownerName = match ($log->user_type) {
                            'user' => optional($log->user)->name,
                            'shipping_agency' => optional($log->shippingAgency)->name,
                            default => null,
                        };
                    @endphp
                    <tr>
                        <td data-label="#"><bdi dir="ltr">{{ $coinLogs->firstItem() + $index }}</bdi></td>
                        <td data-label="{{ __('ID') }}"><bdi dir="ltr">{{ $log->id }}</bdi></td>
                        <td data-label="{{ __('Owner') }}"><bdi>{{ $ownerName ?? '-' }}</bdi></td>
                        <td data-label="{{ __('usd') }}"><x-panel.badge tone="success">${{ number_format($log->paid_usd, 2) }}</x-panel.badge></td>
                        <td data-label="{{ __('obtained coins') }}"><bdi dir="ltr">{{ $log->obtained_coins }}</bdi></td>
                        <td data-label="{{ __('payment method') }}">{{ ucfirst((string) $log->method) }}</td>
                        <td data-label="{{ __('Status') }}">
                            @if ($log->status == 1)
                                <x-panel.badge tone="success"><i class="fa fa-check-circle"></i> {{ __('Completed') }}</x-panel.badge>
                            @else
                                <x-panel.badge tone="warning"><i class="fa fa-clock-o"></i> {{ __('Pending') }}</x-panel.badge>
                            @endif
                        </td>
                        <td data-label="{{ __('Transaction Ref') }}"><x-panel.code>{{ $log->trx }}</x-panel.code></td>
                        <td data-label="{{ __('Date') }}"><bdi dir="ltr">{{ $log->created_at }}</bdi></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <x-slot:foot><x-panel.pagination :paginator="$coinLogs->withQueryString()" /></x-slot:foot>
        @else
            <x-panel.empty icon="fa fa-coins">{{ __('No coin logs found.') }}</x-panel.empty>
        @endif
    </x-panel.table>
@endif
