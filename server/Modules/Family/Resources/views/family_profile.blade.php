@php
    $activeTab = request('tab', 'members');
    if ($activeTab === 'targets' && $memberTargets === null) {
        $activeTab = 'members';
    }
    $percent = (int) round($familyLevel['per'] * 100);
    $owner = $family->owner ?? null;
@endphp

<x-panel.profile-header variant="square" :title="$family->name ?? ''" :avatar="getImagePath($family->image ?? null)"
    :meta="[['fa fa-hashtag', 'ID: ' . $family->id, true], ['fa fa-crown', __('Owner') . ': ' . ($owner->name ?? '') . ' (' . ($owner->uid ?? '') . ')'], ['fa fa-calendar', (string) $family->created_at, true]]"
    :stats="[[__('members'), $family->members_count], [__('family::admin.admin'), $family->admins_num], [__('Max Members'), $family->num], [__('Max Admins'), $family->num_admins]]">
    <x-slot:actions><x-panel.button icon="fa fa-arrow-left" :href="url('admin/families')">{{ __('Go Back') }}</x-panel.button></x-slot:actions>
</x-panel.profile-header>

<x-panel.card icon="fa fa-trophy" :title="$familyLevel['level_name'] ?: __('No Level')" :subtitle="__('Total Diamonds') . ': ' . number_format($familyLevel['family_exp'])">
    <x-slot:actions>
        @if (! $familyLevel['is_last_level'])
            <x-panel.badge tone="accent">{{ __('Next') }}: {{ $familyLevel['next_name'] }} - {{ number_format($familyLevel['rem']) }} {{ __('remaining') }}</x-panel.badge>
        @else
            <x-panel.badge tone="success"><i class="fa fa-trophy"></i> {{ __('Max Level') }}</x-panel.badge>
        @endif
    </x-slot:actions>
    <div class="pnl-progress" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" style="--v:{{ $percent }}%"><i></i></div>
    <div class="pnl-hint">
        <bdi dir="ltr">{{ number_format($familyLevel['level_exp']) }}</bdi> - <bdi dir="ltr">{{ $percent }}%</bdi> - <bdi dir="ltr">{{ number_format($familyLevel['next_exp']) }}</bdi>
    </div>
</x-panel.card>

<x-panel.tabs :label="__('Family')">
    <x-panel.tab href="?tab=members" icon="fa fa-users" :active="$activeTab === 'members'">{{ __('members') }}</x-panel.tab>
    @if ($memberTargets !== null)
        <x-panel.tab href="?tab=targets" icon="fa fa-bullseye" :active="$activeTab === 'targets'">{{ __('Targets') }}</x-panel.tab>
    @endif
</x-panel.tabs>

@if ($activeTab === 'members')
    @php $filterType = is_array(request('type')) ? null : request('type'); @endphp
    <x-panel.table :title="__('members')" mobile="stack">
        <x-slot:toolbar>
            <form action="{{ url('admin/families/' . $family->id) }}" method="get" class="pnl-toolbar__form">
                <input type="hidden" name="tab" value="members">
                <div class="pnl-selectwrap"><select name="type" class="pnl-select" aria-label="{{ __('type') }}">
                    <option value="">{{ __('select') }}</option>
                    <option value="2" @selected($filterType === '2')>{{ __('Owner') }}</option>
                    <option value="1" @selected($filterType === '1')>{{ __('family::admin.admin') }}</option>
                    <option value="0" @selected($filterType === '0')>{{ __('members') }}</option>
                </select></div>
                <x-panel.button type="submit" icon="fa fa-search">{{ __('Search') }}</x-panel.button>
                <x-panel.button variant="ghost" icon="fa fa-undo" :href="url('admin/families/' . $family->id . '?tab=members')">{{ __('Reset') }}</x-panel.button>
            </form>
        </x-slot:toolbar>
        <table class="pnl-table">
            <thead><tr><th scope="col">#</th><th scope="col">{{ __('user') }}</th><th scope="col">{{ __('type') }}</th><th scope="col" class="w-act">{{ __('Actions') }}</th></tr></thead>
            <tbody>
            @forelse ($familyMembers as $index => $familyMember)
                <tr id="member-row-{{ $familyMember->id }}">
                    <td data-label="#"><bdi dir="ltr">{{ $familyMembers->firstItem() + $index }}</bdi></td>
                    <td class="cell-user" data-label="{{ __('user') }}"><x-panel.user-cell :user="$familyMember->user" /></td>
                    <td data-label="{{ __('type') }}">
                        @if ($familyMember->user_type == 2)
                            <x-panel.badge tone="warning"><i class="fa fa-crown"></i> {{ __('Owner') }}</x-panel.badge>
                        @elseif ($familyMember->user_type == 1)
                            <x-panel.badge tone="info"><i class="fa fa-shield"></i> {{ __('family::admin.admin') }}</x-panel.badge>
                        @else
                            <x-panel.badge tone="neutral"><i class="fa fa-user"></i> {{ __('members') }}</x-panel.badge>
                        @endif
                    </td>
                    <td class="w-act">
                        @if ($familyMember->user_type != 2)
                            <x-panel.menu>
                                <form method="post" action="{{ url('admin/families/toggle-admin/' . $familyMember->id) }}" data-confirm="{{ $familyMember->user_type == 1 ? __('Are you sure you want to remove admin privileges?') : __('Are you sure you want to make this user an admin?') }}">
                                    @csrf
                                    <button type="submit" data-busy><i class="fa {{ $familyMember->user_type == 1 ? 'fa-user-times' : 'fa-user-plus' }}"></i>{{ $familyMember->user_type == 1 ? __('Remove Admin') : __('Make Admin') }}</button>
                                </form>
                                <hr>
                                <form method="post" action="{{ url('admin/families/kick/' . $familyMember->id) }}" data-confirm="{{ __('Are you sure you want to remove this member?') }}" data-confirm-tone="danger">
                                    @csrf
                                    <button type="submit" class="danger" data-busy><i class="fa fa-times"></i>{{ __('Kick') }}</button>
                                </form>
                            </x-panel.menu>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4"><x-panel.empty icon="fa fa-users">{{ __('No members found.') }}</x-panel.empty></td></tr>
            @endforelse
            </tbody>
        </table>
        <x-slot:foot><x-panel.pagination :paginator="$familyMembers->appends(['tab' => 'members', 'type' => $filterType])" /></x-slot:foot>
    </x-panel.table>
@endif

@if ($activeTab === 'targets')
    <x-panel.table :title="__('Targets')" mobile="scroll">
        <x-slot:actions><x-panel.badge tone="accent">{{ $memberTargets->total() }}</x-panel.badge></x-slot:actions>
        <x-slot:toolbar>
            <form method="GET" action="{{ url('admin/families/' . $family->id) }}" class="pnl-toolbar__form">
                <input type="hidden" name="tab" value="targets">
                <div class="pnl-selectwrap"><select name="month" class="pnl-select" aria-label="{{ __('Month') }}">
                    @for ($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected($month == $m)>{{ \Carbon\Carbon::create()->month($m)->format('F') }}</option>
                    @endfor
                </select></div>
                <div class="pnl-selectwrap"><select name="year" class="pnl-select" aria-label="{{ __('Year') }}">
                    @for ($y = now()->year; $y >= 2020; $y--)
                        <option value="{{ $y }}" @selected($year == $y)>{{ $y }}</option>
                    @endfor
                </select></div>
                <x-panel.button type="submit" icon="fa fa-filter">{{ __('Apply') }}</x-panel.button>
                <x-panel.button variant="ghost" icon="fa fa-times" :href="url('admin/families/' . $family->id . '?tab=targets')">{{ __('Reset') }}</x-panel.button>
            </form>
        </x-slot:toolbar>
        <table class="pnl-table">
            <thead><tr>
                <th scope="col">#</th><th scope="col">{{ __('User') }}</th><th scope="col">{{ __('Diamonds') }}</th><th scope="col">{{ __('Remaining') }}</th>
                <th scope="col">{{ __('Days') }}</th><th scope="col">{{ __('Hours') }}</th><th scope="col">{{ __('Supporters') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($memberTargets as $index => $memberTarget)
                @php
                    // the gifts feature answers (the top three senders to this member for the family, with their users); without it the column is empty
                    $giftLogs = \App\Support\FeatureCalls::call('gifts.family_supporters', collect(), (int) $family->id, (int) $memberTarget->id, (int) $year, (int) $month);

                    // Month total, windows available
                    // when opened - see agency_profile.blade.php's identical fix for
                    // the full reasoning. next_diamond stays the latest window's own
                    // value (a remaining figure, not summable).
                    $windows = $memberTarget->targets;
                    $target = (object) [
                        'user_diamonds' => $windows->sum('user_diamonds'),
                        'next_diamond'  => $windows->first()->next_diamond ?? 0,
                        'user_days'     => $windows->sum('user_days'),
                        'target_days'   => $windows->sum('target_days'),
                        'user_hours'    => $windows->sum('user_hours'),
                        'target_hours'  => $windows->sum('target_hours'),
                    ];
                @endphp
                <tr>
                    <td data-label="#"><bdi dir="ltr">{{ $memberTargets->firstItem() + $index }}</bdi></td>
                    <td class="cell-user" data-label="{{ __('User') }}"><x-panel.user-cell :user="$memberTarget" /></td>
                    <td data-label="{{ __('Diamonds') }}"><x-panel.badge tone="warning"><i class="fa fa-gem"></i> {{ number_format($target->user_diamonds ?? 0) }}</x-panel.badge></td>
                    <td data-label="{{ __('Remaining') }}"><x-panel.badge tone="danger"><i class="fa fa-arrow-down"></i> {{ number_format($target->next_diamond ?? 0) }}</x-panel.badge></td>
                    <td data-label="{{ __('Days') }}"><bdi dir="ltr">{{ ($target->user_days ?? 0) . '/' . ($target->target_days ?? 0) }}</bdi></td>
                    <td data-label="{{ __('Hours') }}"><bdi dir="ltr">{{ ($target->user_hours ?? 0) . '/' . ($target->target_hours ?? 0) }}</bdi></td>
                    <td data-label="{{ __('Supporters') }}">
                        <div class="pnl-stack">
                            @foreach ($giftLogs as $supporter)
                                <x-panel.user-cell :user="$supporter->sender" />
                            @endforeach
                        </div>
                    </td>
                </tr>
                @if ($windows->count() > 1)
                    <tr>
                        <td colspan="7">
                            <details>
                                <summary>{{ __('Windows') }} ({{ $windows->count() }})</summary>
                                <table class="pnl-table pnl-table--compact">
                                    <thead><tr>
                                        <th scope="col">{{ __('Period') }}</th><th scope="col"><i class="fa fa-gem" aria-hidden="true"></i></th>
                                        <th scope="col">{{ __('Remaining') }}</th><th scope="col">{{ __('Days') }}</th><th scope="col">{{ __('Hours') }}</th>
                                    </tr></thead>
                                    <tbody>
                                    @foreach ($windows as $window)
                                        <tr>
                                            <td><bdi dir="ltr">{{ $window->period_start }} - {{ $window->period_end }}</bdi></td>
                                            <td><bdi dir="ltr">{{ $window->user_diamonds ?? 0 }}</bdi></td>
                                            <td><bdi dir="ltr">{{ $window->next_diamond ?? 0 }}</bdi></td>
                                            <td><bdi dir="ltr">{{ ($window->user_days ?? 0) }}/{{ ($window->target_days ?? 0) }}</bdi></td>
                                            <td><bdi dir="ltr">{{ ($window->user_hours ?? 0) }}/{{ ($window->target_hours ?? 0) }}</bdi></td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </details>
                        </td>
                    </tr>
                @endif
            @empty
                <tr><td colspan="7"><x-panel.empty icon="fa fa-bullseye">{{ __('No target data available') }}</x-panel.empty></td></tr>
            @endforelse
            </tbody>
        </table>
        <x-slot:foot><x-panel.pagination :paginator="$memberTargets->appends(['tab' => 'targets', 'month' => $month, 'year' => $year])" /></x-slot:foot>
    </x-panel.table>
@endif
