@php
    $signedIn = \Encore\Admin\Facades\Admin::user();
    $allowed = fn (string $permission) => $signedIn->can($permission . '-switch-agencies') || $signedIn->can('*');
    // the agency's money (its earnings, the members' dollars, the charges it sent, its dollar target) is the platform admin's page only: a
    // portal draws none of it, whatever permission its account holds (owner 2026-11-05; the includer says which page this is, a missing
    // flag is a portal)
    $showsMoney = (bool) ($showsMoney ?? false);
    $visibleTabs = array_keys(array_filter([
        'members' => $allowed('member'),
        'charges' => $showsMoney && $allowed('charge-history'),
        'earnings' => $showsMoney && $allowed('earnings-transfer'),
        'requests' => $allowed('join'),
        'targets' => $allowed('target'),
        'gift-log' => $showGifts,
    ]));
    // an old bookmark names a tab by its first letters (?tab=target): the first tab that starts with the word
    $requestedTab = is_string(request('tab')) ? request('tab') : '';
    $activeTab = collect($visibleTabs)->first(fn ($t) => $requestedTab !== '' && str_starts_with($t, $requestedTab)) ?? ($visibleTabs[0] ?? null); // an account that may open no tab of this portal sees the header and the cards only

    $hasOwner = ! empty($agency?->owner?->id);
    $ownerUrl = $hasOwner ? url($prefix . ($ownerPath ?? '/users/') . $agency->owner->id) : url($prefix . "/agencies/{$agency->id}/edit");
    // the BD page each portal has: the platform admin and the region's `user-Bds`, the country's `usersBd`; a BD's own portal has none
    $bdPage = ['admin' => '/user-Bds/', 'region' => '/user-Bds/', 'country' => '/usersBd/'][$prefix] ?? null;
    $bdUrl = ($bdPage && ! empty($agency?->bd?->id)) ? url($prefix . $bdPage . $agency->bd->id) : null;
    $pages = fn (array $keep) => collect($keep)->mapWithKeys(fn ($p, $name) => [$name => $p?->currentPage()])->filter()->all();
@endphp

<x-panel.profile-header variant="square" :title="$agency?->name ?? ''" :avatar="$imageUrl ?? asset('images/icon-agency.jpg')"
    :meta="[['fa fa-id-badge', __('agencyapp::dashboard.agency_id') . ': ' . $agency->id, true], ['fa fa-phone', __('Phone') . ': ' . $phone, true]] + ($showAudit ? [['fa fa-calendar', __('created at') . ': ' . \Carbon\Carbon::parse($agency->created_at)->format('Y-m-d'), true], ['fa fa-user-cog', __('created by') . ': ' . ($adminUser->name ?? '')]] : [])"
    :stats="$showsMoney ? [[__('earnings'), number_format(truncateAndTrim($agency->salary ?? 0))], [__('diamonds'), number_format(truncateAndTrim($sumTargets ?? 0))]] : []">
    <x-slot:actions><x-panel.button icon="fa fa-arrow-left" :href="$backUrl">{{ __('Go Back') }}</x-panel.button></x-slot:actions>
</x-panel.profile-header>

<div class="pnl-grid pnl-grid--even">
    <x-panel.card icon="fa fa-crown" :title="__('Owner')" variant="interactive" :href="$ownerUrl">
        @if ($hasOwner)
            {!! \Modules\AgencyApp\Admin\Support\GridCells::person($agency->owner->name ?? 'N/A', 'UID: ' . ($agency->owner->uid ?? 'N/A'), null, getImagePath(\App\Support\Avatar::of($agency->owner))) !!}
        @else
            <x-panel.empty icon="fa fa-user-slash">{{ __('No owner has been appointed yet') }}
                <x-slot:action><x-panel.button icon="fa fa-user-plus" :href="$ownerUrl">{{ __('Appoint an owner') }}</x-panel.button></x-slot:action>
            </x-panel.empty>
        @endif
    </x-panel.card>
    <x-panel.card icon="fa fa-headset" :title="__('BD')" variant="interactive" :href="$bdUrl">
        {!! \Modules\AgencyApp\Admin\Support\GridCells::person(\App\Support\Identity\AccountName::of($agency?->bd, 'N/A'), 'ID: ' . ($agency?->bd?->id ?? 'N/A'), null, getImagePath($agency?->bd?->avatar)) !!}
    </x-panel.card>
</div>

@include('agencyapp::partials.agency-top-performers', ['userUrlFor' => $userUrlFor])

<x-panel.tabs :label="__('Agency')">
    @if ($allowed('member'))
        <x-panel.tab href="?tab=members" icon="fa fa-users" :active="$activeTab === 'members'">{{ __('Members') }}</x-panel.tab>
    @endif
    @if ($showsMoney && $allowed('charge-history'))
        <x-panel.tab href="?tab=charges" icon="fa fa-credit-card" :active="$activeTab === 'charges'">{{ __('Charge History') }}</x-panel.tab>
    @endif
    @if ($showsMoney && $allowed('earnings-transfer'))
        <x-panel.tab href="?tab=earnings" icon="fa fa-money" :active="$activeTab === 'earnings'">{{ __('Earnings') }}</x-panel.tab>
    @endif
    @if ($allowed('join'))
        <x-panel.tab href="?tab=requests" icon="fa fa-user-plus" :active="$activeTab === 'requests'">{{ __('Join Requests') }}</x-panel.tab>
    @endif
    @if ($allowed('target'))
        <x-panel.tab href="?tab=targets" icon="fa fa-bullseye" :active="$activeTab === 'targets'">{{ __('Targets') }}</x-panel.tab>
    @endif
    @if ($showGifts)
        <x-panel.tab href="?tab=gift-log" icon="fa fa-gift" :active="$activeTab === 'gift-log'">{{ __('gifts') }}</x-panel.tab>
    @endif
</x-panel.tabs>

@if ($activeTab === 'members')
    <x-panel.table :title="__('Agency Members')" mobile="stack">
        <x-slot:actions><x-panel.badge tone="accent">{{ optional($members)->total() ?? 0 }} {{ __('Members') }}</x-panel.badge></x-slot:actions>
        <x-slot:toolbar>
            <form action="{{ url($prefix . '/agencies/profile/' . $agency->id) }}" method="GET" class="pnl-toolbar__form" pjax-container>
                <input type="hidden" name="tab" value="members">
                <input type="hidden" name="members_page" value="{{ request()->get('members_page', 1) }}">
                <input type="text" name="uid" class="pnl-input" value="{{ request('uid') }}" placeholder="{{ __('Search by UID...') }}" aria-label="UID">
                <x-panel.button type="submit" icon="fa fa-search">{{ __('Search') }}</x-panel.button>
                <x-panel.button variant="ghost" icon="fa fa-undo" :href="url($prefix . '/agencies/profile/' . $agency->id . '?tab=members')">{{ __('Reset') }}</x-panel.button>
            </form>
        </x-slot:toolbar>
        <table class="pnl-table">
            <thead><tr>
                <th scope="col">#</th><th scope="col">{{ __('Member') }}</th><th scope="col">{{ __('Reals') }}</th><th scope="col">{{ __('Moments') }}</th>
                <th scope="col">{{ __('Live Hours') }}</th><th scope="col">{{ __('Monthly DI') }}</th>@if ($showsMoney)<th scope="col">{{ __('Earnings') }}</th>@endif<th scope="col">{{ __('Role') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($members ?? [] as $index => $member)
                @php
                    $row = $memberRows[$member->id];
                    $isAdmin = $row['isAdmin'];
                    $isOwner = $row['isOwner'];
                @endphp
                <tr>
                    <td data-label="#"><bdi dir="ltr">{{ $index + 1 + (($members->currentPage() - 1) * $members->perPage()) }}</bdi></td>
                    <td class="cell-user" data-label="{{ __('Member') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($member->name ?? '', 'UID: ' . ($member->uid ?? ''), url($prefix . "/users/{$member->id}"), getImagePath(\App\Support\Avatar::of($member))) !!}</td>
                    <td data-label="{{ __('Reals') }}">@include('agencyapp::partials.engagement', ['upload' => $row['reel']['upload'] ?? '0/0', 'likes' => $row['reel']['likes'] ?? '0/0', 'comments' => $row['reel']['comments'] ?? '0/0'])</td>
                    <td data-label="{{ __('Moments') }}">@include('agencyapp::partials.engagement', ['upload' => $row['moment']['upload'] ?? '0/0', 'likes' => $row['moment']['likes'] ?? '0/0', 'comments' => $row['moment']['comments'] ?? '0/0'])</td>
                    <td data-label="{{ __('Live Hours') }}"><x-panel.badge tone="warning"><i class="fa fa-clock-o"></i> {{ $row['liveHours'] }}</x-panel.badge></td>
                    <td data-label="{{ __('Monthly DI') }}"><x-panel.badge tone="success"><x-panel.diamond kind="host" /> {{ number_format($row['monthlyDiamonds']) }}</x-panel.badge></td>
                    @if ($showsMoney)
                    <td data-label="{{ __('Earnings') }}"><x-panel.badge tone="info">{{ $row['salaryByLatestJoin'] }}</x-panel.badge></td>
                    @endif
                    <td data-label="{{ __('Role') }}">
                        <div class="pnl-stack">
                            @if ($isOwner)
                                <x-panel.badge tone="warning"><i class="fa fa-crown"></i> {{ __('Owner') }}</x-panel.badge>
                            @else
                                @if ($isAdmin && $allowed('remove-admin'))
                                    <x-panel.button size="sm" variant="danger" icon="fa fa-user-times" class="remove-admin-btn" data-id="{{ $member->id }}">{{ __('remove_admin') }}</x-panel.button>
                                @elseif (! $isAdmin && $allowed('make-admin'))
                                    <x-panel.button size="sm" variant="primary" icon="fa fa-shield" class="make-admin-btn" data-id="{{ $member->id }}">{{ __('Make Admin') }}</x-panel.button>
                                @endif
                                @if ($allowed('kick'))
                                    <x-panel.button size="sm" icon="fa fa-sign-out" class="kick-member-btn" data-id="{{ $member->id }}">{{ __('kick') }}</x-panel.button>
                                @endif
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $showsMoney ? 8 : 7 }}"><x-panel.empty icon="fa fa-users">{{ __('No members found') }} - {{ __('Members will appear here once they join the agency') }}</x-panel.empty></td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($members)
            <x-slot:foot><x-panel.pagination :paginator="$members->appends(['tab' => 'members'] + $pages(['charges_page' => $charges, 'earnings_page' => $targetEarnings, 'join_page' => $agencyJoinRequests, 'target_page' => $memberTargets]))" /></x-slot:foot>
        @endif
    </x-panel.table>
@endif

@if ($showsMoney && $activeTab === 'charges')
    <x-panel.table :title="__('Charge History')" mobile="stack">
        <x-slot:actions><x-panel.badge tone="accent">{{ optional($charges)->total() ?? 0 }} {{ __('Records') }}</x-panel.badge></x-slot:actions>
        <table class="pnl-table">
            <thead><tr><th scope="col">#</th><th scope="col">{{ __('receiver') }}</th><th scope="col">{{ __('coins') }}</th><th scope="col">{{ __('USD') }}</th><th scope="col">{{ __('Created at') }}</th></tr></thead>
            <tbody>
            @forelse ($charges ?? [] as $charge)
                @php $receiver = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getReceiverInfo($charge); @endphp
                <tr>
                    <td data-label="#"><bdi dir="ltr">{{ $charge->id }}</bdi></td>
                    <td class="cell-user" data-label="{{ __('receiver') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($receiver['name'] ?? '-', 'UID: ' . ($receiver['uid'] ?? '-'), null, getImagePath($receiver['image'] ?? null)) !!}</td>
                    <td data-label="{{ __('coins') }}"><x-panel.badge tone="warning"><i class="fa fa-database"></i> {{ number_format($charge->amount) }}</x-panel.badge></td>
                    <td data-label="{{ __('USD') }}"><x-panel.badge tone="success">$ {{ number_format($charge->usd, 2) }}</x-panel.badge></td>
                    <td data-label="{{ __('Created at') }}"><bdi dir="ltr">{{ \Carbon\Carbon::parse($charge->created_at)->format('Y-m-d H:i') }}</bdi></td>
                </tr>
            @empty
                <tr><td colspan="5"><x-panel.empty icon="fa fa-credit-card">{{ __('No charge history') }} - {{ __('Charge transactions will appear here') }}</x-panel.empty></td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($charges)
            <x-slot:foot><x-panel.pagination :paginator="$charges->appends(['tab' => 'charges'] + $pages(['members_page' => $members, 'earnings_page' => $targetEarnings, 'join_page' => $agencyJoinRequests, 'target_page' => $memberTargets]))" /></x-slot:foot>
        @endif
    </x-panel.table>
@endif

@if ($showsMoney && $activeTab === 'earnings')
    <x-panel.table :title="__('earnings')" mobile="stack">
        <x-slot:actions><x-panel.badge tone="accent">{{ optional($targetEarnings)->total() ?? 0 }} {{ __('Records') }}</x-panel.badge></x-slot:actions>
        <table class="pnl-table">
            <thead><tr>
                <th scope="col">#</th><th scope="col">{{ __('net earnings') }}</th><th scope="col">{{ __('earnings') }}</th><th scope="col">{{ __('withdrawal') }}</th>
                <th scope="col">{{ __('Target') }}</th><th scope="col">{{ __('month') }}</th><th scope="col">{{ __('year') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($targetEarnings ?? [] as $index => $targetEarning)
                <tr>
                    <td data-label="#"><bdi dir="ltr">{{ $index + 1 + (($targetEarnings->currentPage() - 1) * $targetEarnings->perPage()) }}</bdi></td>
                    <td data-label="{{ __('net earnings') }}"><x-panel.badge tone="success">{{ truncateAndTrim(@$targetEarning->earning_usd - $targetEarning->cut_amount) }}</x-panel.badge></td>
                    <td data-label="{{ __('earnings') }}"><x-panel.badge tone="info">{{ truncateAndTrim(@$targetEarning->earning_usd) }}</x-panel.badge></td>
                    <td data-label="{{ __('withdrawal') }}"><x-panel.badge tone="danger">{{ truncateAndTrim(@$targetEarning->cut_amount) }}</x-panel.badge></td>
                    <td data-label="{{ __('Target') }}"><x-panel.badge tone="info"><x-panel.diamond kind="host" /> {{ @$sumTargets }}</x-panel.badge></td>
                    <td data-label="{{ __('month') }}"><bdi dir="ltr">{{ @$targetEarning->month ?? '' }}</bdi></td>
                    <td data-label="{{ __('year') }}"><bdi dir="ltr">{{ @$targetEarning->year ?? '' }}</bdi></td>
                </tr>
            @empty
                <tr><td colspan="7"><x-panel.empty icon="fa fa-money">{{ __('No earnings records') }} - {{ __('Earnings data will appear here') }}</x-panel.empty></td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($targetEarnings)
            <x-slot:foot><x-panel.pagination :paginator="$targetEarnings->appends(['tab' => 'earnings'] + $pages(['members_page' => $members, 'charges_page' => $charges, 'join_page' => $agencyJoinRequests, 'target_page' => $memberTargets]))" /></x-slot:foot>
        @endif
    </x-panel.table>
@endif

@if ($activeTab === 'requests')
    <x-panel.table :title="__('Agency join request')" mobile="stack">
        <x-slot:actions><x-panel.badge tone="accent">{{ optional($agencyJoinRequests)->total() ?? 0 }} {{ __('Requests') }}</x-panel.badge></x-slot:actions>
        <table class="pnl-table">
            <thead><tr><th scope="col">#</th><th scope="col">{{ __('User') }}</th><th scope="col">{{ __('WhatsApp') }}</th><th scope="col">{{ __('Country') }}</th><th scope="col">{{ __('Action') }}</th></tr></thead>
            <tbody>
            @forelse ($agencyJoinRequests ?? [] as $index => $agencyJoinRequest)
                @php
                    $user = $agencyJoinRequest->user;
                    $country = $user->country;
                @endphp
                <tr>
                    <td data-label="#"><bdi dir="ltr">{{ $agencyJoinRequests->firstItem() + $index }}</bdi></td>
                    <td class="cell-user" data-label="{{ __('User') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($user->name ?? '-', 'UID: ' . ($user->uid ?? '-'), $user ? url($prefix . "/users/{$user->id}") : null, getImagePath(\App\Support\Avatar::of($user))) !!}</td>
                    <td data-label="{{ __('WhatsApp') }}"><x-panel.badge tone="success" :href="'https://wa.me/' . $user->phone"><i class="fa fa-whatsapp"></i> {{ $user->phone }}</x-panel.badge></td>
                    <td data-label="{{ __('Country') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::flag(getImagePath($country?->flag ?? ''), $country?->transName()) !!}</td>
                    <td data-label="{{ __('Action') }}">
                        <div class="pnl-row-c pnl-row-c--6">
                            <x-panel.button size="sm" variant="primary" icon="fa fa-check" class="accept-btn" data-id="{{ $agencyJoinRequest->id }}">{{ __('Accept') }}</x-panel.button>
                            <x-panel.button size="sm" variant="danger" icon="fa fa-times" class="reject-btn" data-id="{{ $agencyJoinRequest->id }}">{{ __('Reject') }}</x-panel.button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><x-panel.empty icon="fa fa-user-plus">{{ __('No join requests') }} - {{ __('New join requests will appear here') }}</x-panel.empty></td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($agencyJoinRequests)
            <x-slot:foot><x-panel.pagination :paginator="$agencyJoinRequests->appends(['tab' => 'requests'] + $pages(['members_page' => $members, 'earnings_page' => $targetEarnings, 'charges_page' => $charges, 'target_page' => $memberTargets]))" /></x-slot:foot>
        @endif
    </x-panel.table>
@endif

@if ($activeTab === 'gift-log')
    <x-panel.stat-grid size="sm">
        <x-panel.stat-card :label="__('total diamonds')" :value="number_format(@$diamonds)" :image="asset('images/diamond.jpg')" />
    </x-panel.stat-grid>
    <x-panel.table :title="__('gift Reports')" mobile="scroll">
        <x-slot:toolbar>
            <form action="{{ url($prefix . '/agencies/profile/' . $agency->id) }}" method="GET" class="pnl-toolbar__form" pjax-container>
                <input type="hidden" name="tab" value="gift-log">
                <input type="hidden" name="gift_page" value="{{ request()->get('gift_page', 1) }}">
                <input type="text" name="uid" class="pnl-input" value="{{ request('uid') }}" placeholder="UID" aria-label="UID">
                <input type="date" name="start_at" class="pnl-input" value="{{ request('start_at') }}" aria-label="{{ __('From Date') }}">
                <input type="date" name="end_at" class="pnl-input" value="{{ request('end_at') }}" aria-label="{{ __('To Date') }}">
                <x-panel.button type="submit" icon="fa fa-search">{{ __('Search') }}</x-panel.button>
                <x-panel.button variant="ghost" icon="fa fa-undo" :href="url($prefix . '/agencies/profile/' . $agency->id . '?tab=gift-log')">{{ __('Reset') }}</x-panel.button>
            </form>
        </x-slot:toolbar>
        <table class="pnl-table">
            <thead><tr>
                <th scope="col">#</th><th scope="col">{{ __('Sender') }}</th><th scope="col">{{ __('Receiver') }}</th><th scope="col">{{ __('room') }}</th>
                <th scope="col">{{ __('gift') }}</th><th scope="col">{{ __('quantity') }}</th><th scope="col">{{ __('price') }}</th><th scope="col">{{ __('Created at') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($giftSLogs ?? [] as $giftSLog)
                @php
                    $sender = $giftSLog->sender;
                    $receiver = $giftSLog->receiver;
                    $giftName = $giftSLog->gift ? (\App\Support\LocalizedText::of($giftSLog->gift, 'name') ?? '') : '';
                @endphp
                <tr>
                    <td data-label="#"><bdi dir="ltr">{{ $giftSLog->id }}</bdi></td>
                    <td class="cell-user" data-label="{{ __('Sender') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($sender->name ?? '', $sender->uid ?? '', url('admin/users/' . ($sender->id ?? 0)), getImagePath(\App\Support\Avatar::of($sender))) !!}</td>
                    <td class="cell-user" data-label="{{ __('Receiver') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($receiver->name ?? '', $receiver->uid ?? '', url('admin/users/' . ($receiver->id ?? 0)), getImagePath(\App\Support\Avatar::of($receiver))) !!}</td>
                    <td class="cell-user" data-label="{{ __('room') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($giftSLog->room->room_name ?? '-', $giftSLog->room->type ?? '-', null, getImagePath($giftSLog->room->room_cover ?? null)) !!}</td>
                    <td class="cell-user" data-label="{{ __('gift') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($giftName, '#' . ($giftSLog->gift->id ?? 0), url('admin/gifts/' . ($giftSLog->gift->id ?? 0)), getImagePath($giftSLog->gift->img ?? '')) !!}</td>
                    <td data-label="{{ __('quantity') }}"><x-panel.badge>{{ $giftSLog->giftNum }}</x-panel.badge></td>
                    <td data-label="{{ __('price') }}"><x-panel.badge tone="success"><i class="fa fa-diamond"></i> {{ $giftSLog->giftPrice }}</x-panel.badge></td>
                    <td data-label="{{ __('Created at') }}"><bdi dir="ltr">{{ \Carbon\Carbon::parse($giftSLog->created_at)->format('Y-m-d H:i') }}</bdi></td>
                </tr>
            @empty
                <tr><td colspan="8"><x-panel.empty icon="fa fa-gift">{{ __('gift Reports') }}</x-panel.empty></td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($giftSLogs instanceof \Illuminate\Pagination\LengthAwarePaginator)
            <x-slot:foot><x-panel.pagination :paginator="$giftSLogs->appends(['tab' => 'gift-log', 'start_at' => request('start_at'), 'end_at' => request('end_at'), 'uid' => request('uid')])" /></x-slot:foot>
        @endif
    </x-panel.table>
@endif

@if ($activeTab === 'targets')
    @if ($showsMoney)
    <x-panel.stat-grid>
        <x-panel.stat-card :label="__('Target')" :value="truncateAndTrim($agencyTarget)" icon="fa fa-bullseye" tone="accent" />
        <x-panel.stat-card :label="__('Agency Rate')" :value="$rate" icon="fa fa-line-chart" tone="success" />
    </x-panel.stat-grid>
    @endif

    @php
        // the EXP is the gifts' coin value: the platform admin reads it, a portal sees the ranking alone (#1, #2 ... - the coordinator's
        // decision on Karam's crawl 11-12, the gift-log rule)
        $boardNote = fn ($log, int $i) => $showsMoney ? number_format($log->exp) . ' EXP' : '#' . ($i + 1);
    @endphp
    <div class="pnl-grid pnl-grid--even">
        @include('agencyapp::partials.performers', [
            'title' => __('Agency Stars'),
            'icon' => 'fa fa-star',
            'rows' => ($stars ?? collect())->values()->map(fn ($log, $i) => ['user' => $log->receiver, 'note' => $boardNote($log, $i)])->all(),
            'emptyText' => __('No stars data available'),
            'userUrlFor' => $userUrlFor,
        ])
        @include('agencyapp::partials.performers', [
            'title' => __('Agency Heroes'),
            'icon' => 'fa fa-shield',
            'rows' => ($heroes ?? collect())->values()->map(fn ($log, $i) => ['user' => $log->sender, 'note' => $boardNote($log, $i)])->all(),
            'emptyText' => __('No heroes available'),
            'userUrlFor' => $userUrlFor,
        ])
    </div>

    <x-panel.table :title="__('Agency Targets')" mobile="scroll">
        <x-slot:actions>
            @if (! empty($targetWindowLabel))<x-panel.badge>{{ __('Last window') }}: {{ $targetWindowLabel }}</x-panel.badge>@endif
            <x-panel.badge tone="accent">{{ $memberTargets ? $memberTargets->total() : 0 }} {{ __('Members') }}</x-panel.badge>
        </x-slot:actions>
        <x-slot:toolbar>
            <form method="GET" action="{{ url($prefix . '/agencies/profile/' . $agency->id) }}" class="pnl-toolbar__form">
                <input type="hidden" name="tab" value="targets">
                <div class="pnl-selectwrap"><select name="month" class="pnl-select" aria-label="{{ __('Month') }}">
                    <option value="">{{ __('All Months') }}</option>
                    @for ($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected(request('month', now()->month) == $m)>{{ \Carbon\Carbon::create()->month($m)->format('F') }}</option>
                    @endfor
                </select></div>
                <div class="pnl-selectwrap"><select name="year" class="pnl-select" aria-label="{{ __('Year') }}">
                    <option value="">{{ __('All Years') }}</option>
                    @for ($y = now()->year; $y >= 2020; $y--)
                        <option value="{{ $y }}" @selected(request('year', now()->year) == $y)>{{ $y }}</option>
                    @endfor
                </select></div>
                <x-panel.button type="submit" icon="fa fa-filter">{{ __('Apply') }}</x-panel.button>
                @if (request()->has('month') || request()->has('year'))
                    <x-panel.button variant="ghost" icon="fa fa-undo" :href="url($prefix . '/agencies/profile/' . $agency->id . '?tab=targets')">{{ __('Reset') }}</x-panel.button>
                @endif
            </form>
        </x-slot:toolbar>
        <table class="pnl-table">
            <thead><tr>
                <th scope="col">#</th><th scope="col">{{ __('User') }}</th><th scope="col">{{ __('Diamonds') }}</th><th scope="col">{{ __('Remaining') }}</th><th scope="col">{{ __('Days') }}</th>
                <th scope="col">{{ __('Hours') }}</th><th scope="col">{{ __('Moments') }}</th><th scope="col">{{ __('Reels') }}</th><th scope="col">{{ __('Supporters') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($memberTargets ?? [] as $index => $memberTarget)
                @php
                    $row = $targetRows[$memberTarget->id];
                    // the month's total, with the individual windows available when the row is opened (owner decision #20, 2026-09-29); next_diamond is a
                    // REMAINING figure, not a quantity, so it stays the latest window's own value
                    $windows = $memberTarget->targets;
                    $target = (object) [
                        'user_diamonds' => $windows->sum('user_diamonds'),
                        'next_diamond' => $windows->first()->next_diamond ?? 0,
                        'user_days' => $windows->sum('user_days'),
                        'target_days' => $windows->sum('target_days'),
                        'user_hours' => $windows->sum('user_hours'),
                        'target_hours' => $windows->sum('target_hours'),
                    ];
                @endphp
                <tr>
                    <td data-label="#"><bdi dir="ltr">{{ $memberTargets->firstItem() + $index }}</bdi></td>
                    <td class="cell-user" data-label="{{ __('User') }}">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($memberTarget->name ?? '-', (string) ($memberTarget->uid ?? '-'), null, getImagePath(\App\Support\Avatar::of($memberTarget))) !!}</td>
                    <td data-label="{{ __('Diamonds') }}"><x-panel.badge tone="success"><x-panel.diamond kind="host" /> {{ $target->user_diamonds ?? 0 }}</x-panel.badge></td>
                    <td data-label="{{ __('Remaining') }}"><x-panel.badge tone="warning">{{ $target->next_diamond ?? 0 }}</x-panel.badge></td>
                    <td data-label="{{ __('Days') }}"><x-panel.badge><bdi dir="ltr">{{ $target->user_days ?? 0 }}/{{ $target->target_days ?? 0 }}</bdi></x-panel.badge></td>
                    <td data-label="{{ __('Hours') }}"><x-panel.badge><bdi dir="ltr">{{ $target->user_hours ?? 0 }}/{{ $target->target_hours ?? 0 }}</bdi></x-panel.badge></td>
                    <td data-label="{{ __('Moments') }}">@include('agencyapp::partials.engagement', ['upload' => $row['moment']['upload'] ?? '0/0', 'likes' => $row['moment']['likes'] ?? '0/0', 'comments' => $row['moment']['comments'] ?? '0/0'])</td>
                    <td data-label="{{ __('Reels') }}">@include('agencyapp::partials.engagement', ['upload' => $row['reel']['upload'] ?? '0/0', 'likes' => $row['reel']['likes'] ?? '0/0', 'comments' => $row['reel']['comments'] ?? '0/0'])</td>
                    <td data-label="{{ __('Supporters') }}">
                        <div class="pnl-row-c pnl-row-c--tight">
                            @foreach ($row['topSupporters'] ?? [] as $supporter)
                                <x-panel.avatar size="xs" :src="getImagePath(\App\Support\Avatar::of($supporter->sender))" :name="$supporter->sender->name ?? ''" :title="$supporter->sender->name ?? ''" />
                            @endforeach
                        </div>
                    </td>
                </tr>
                @if ($windows->count() > 1)
                    <tr>
                        <td colspan="9">
                            <x-panel.fold :title="__('Windows') . ' (' . $windows->count() . ')'">
                                <table class="pnl-table">
                                    <thead><tr><th scope="col">{{ __('Period') }}</th><th scope="col"><x-panel.diamond kind="host" /></th><th scope="col">{{ __('Remaining') }}</th><th scope="col">{{ __('Days') }}</th><th scope="col">{{ __('Hours') }}</th></tr></thead>
                                    <tbody>
                                    @foreach ($windows as $window)
                                        <tr>
                                            <td><bdi dir="ltr">{{ $window->period_start }} - {{ $window->period_end }}</bdi></td>
                                            <td><bdi dir="ltr">{{ $window->user_diamonds ?? 0 }}</bdi></td>
                                            <td><bdi dir="ltr">{{ $window->next_diamond ?? 0 }}</bdi></td>
                                            <td><bdi dir="ltr">{{ $window->user_days ?? 0 }}/{{ $window->target_days ?? 0 }}</bdi></td>
                                            <td><bdi dir="ltr">{{ $window->user_hours ?? 0 }}/{{ $window->target_hours ?? 0 }}</bdi></td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </x-panel.fold>
                        </td>
                    </tr>
                @endif
            @empty
                <tr><td colspan="9"><x-panel.empty icon="fa fa-bullseye">{{ __('No target data available') }} - {{ __('Target data will appear here when available') }}</x-panel.empty></td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($memberTargets)
            <x-slot:foot><x-panel.pagination :paginator="$memberTargets->appends(['tab' => 'targets', 'month' => request('month'), 'year' => request('year')] + $pages(['members_page' => $members, 'earnings_page' => $targetEarnings, 'charges_page' => $charges, 'join_page' => $agencyJoinRequests]))" /></x-slot:foot>
        @endif
    </x-panel.table>
@endif

{{-- the row actions use the panel's own confirm and toast (panel-kit.js) --}}
<script>
    @include('agencyapp::partials.agency-profile-ready-script')
</script>
