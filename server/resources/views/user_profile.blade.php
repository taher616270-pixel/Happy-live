{{-- The admin's profile of one user (admin/users/{id}): the BASE's own facts only - the identity card, the overview (general information, device,
     status), the device history and the bans. Everything a feature knows about a user (its figures, balances, records, items...) is drawn by that
     feature: a header line (ProfileFacts 'profile.meta'), a chip (PanelSlots 'profile.chip'), a labelled row ('profile.row'), an action
     ('profile.action') or a whole section (ProfileTabs). Drawn from the panel kit only; the title and the breadcrumb belong to the layout. --}}
@php
    $activeTab = $activeTab ?? request('tab', 'overview');
    $admin = \Encore\Admin\Facades\Admin::user();
    $canEdit = $admin && ($admin->can('edit-users') || $admin->can('*'));
    $canBans = $admin && ($admin->can('browse-bans') || $admin->can('*'));
    $metaLines = \App\Admin\Support\ProfileFacts::meta($user, 'profile');
    $chips = collect(\App\Admin\Support\PanelSlots::all('profile.chip'))->sortBy(fn ($c) => $c['order'] ?? 100)->filter(fn ($c) => ! isset($c['visible']) || ($c['visible'])($user))->take(4);
    $rows = collect(\App\Admin\Support\PanelSlots::all('profile.row'))->sortBy(fn ($r) => $r['order'] ?? 100)->filter(fn ($r) => ! isset($r['visible']) || ($r['visible'])($user));
    $actions = collect(\App\Admin\Support\PanelSlots::all('profile.action'))->sortBy(fn ($a) => $a['order'] ?? 100)->filter(fn ($a) => ! isset($a['visible']) || ($a['visible'])($user));

    // the head is the identity and how he is now: the plain id first, then photo and name, then the public number a feature adds (UserNumber).
    // The blocked and banned badges stay in the head (the state is part of the identity); email and registration date are in the overview only.
    $headMeta = [];
    foreach ($metaLines as [$metaIcon, $metaText, $metaLtr]) {
        $headMeta[] = [$metaIcon, $metaText, $metaLtr];
    }
    [$presenceText, $presenceTone] = \App\Admin\Support\UserProfileData::presence($user);
    $headBadges = [[$presenceText, $presenceTone]];
    if ((int) $user->status === 0) {
        $headBadges[] = [__('Login blocked'), 'danger'];
    }
    if (($profileActiveBans ?? 0) > 0) {
        $headBadges[] = [__('Banned'), 'danger'];
    }
    $headIdentity = \App\Admin\Support\ProfileFacts::identity($user, 'profile');
    $headCovers = \App\Admin\Support\ProfileFacts::covers($user, 'profile');
    $headStats = $chips->map(fn ($chip) => [__($chip['label']), ($chip['value'])($user)])->values()->all();
@endphp

@if ($errors->any())
    <x-panel.alert icon="fa fa-exclamation-circle">{{ $errors->first() }}</x-panel.alert>
@endif
@if (session('status'))
    <x-panel.alert icon="fa fa-check-circle">{{ session('status') }}</x-panel.alert>
@endif

<div id="pjax-container">
    <x-panel.profile-header :title="$displayName" :avatar="$avatarUrl" :covers="$headCovers" :number="$user->id" :identity="$headIdentity" :meta="$headMeta" :badges="$headBadges" :stats="$headStats">
        @if ($rows->isNotEmpty())
            <x-slot:metaItems>
                @foreach ($rows as $row)
                    <span>{{ __($row['label']) }}: {!! ($row['html'])($user) !!}</span>
                @endforeach
            </x-slot:metaItems>
        @endif
        <x-slot:actions>
            <x-panel.button icon="fa fa-arrow-left" :href="admin_url('users')">{{ __('Go Back') }}</x-panel.button>
            @if ($canEdit)
                <x-panel.button variant="primary" icon="fa fa-edit" data-modal="user-edit">{{ __('edit') }}</x-panel.button>
            @endif
            @if ($actions->isNotEmpty())
                <x-panel.menu :label="__('Actions')">
                    @foreach ($actions as $action)
                        {!! ($action['html'])($user) !!}
                    @endforeach
                </x-panel.menu>
            @endif
        </x-slot:actions>
    </x-panel.profile-header>
</div>

<x-panel.tabs :label="__('Profile')">
    <x-panel.tab :href="'?tab=overview'" :active="$activeTab === 'overview'" icon="fa fa-user">{{ __('Overview') }}</x-panel.tab>
    <x-panel.tab :href="'?tab=devices'" :active="$activeTab === 'devices'" icon="fa fa-mobile">{{ __('Devices') }}</x-panel.tab>
    @if ($canBans)
        <x-panel.tab :href="'?tab=bans'" :active="$activeTab === 'bans'" icon="fa fa-ban">{{ __('bans') }}</x-panel.tab>
    @endif
    @foreach ($featureTabs ?? [] as $featureTab)
        <x-panel.tab :href="'?tab=' . $featureTab['key']" :active="$activeTab == $featureTab['key']">{{ $featureTab['label'] }}</x-panel.tab>
    @endforeach
</x-panel.tabs>

@if ($activeTab === 'overview')
    @include('partials.profile_overview_tab')
@endif

@if ($activeTab === 'devices')
    @include('partials.profile_devices_tab')
@endif

@if ($activeTab === 'bans')
    @include('partials.profile_bans_tab')
@endif

{{-- panel_profile_tabs: a feature tab's body is the feature's own HTML, rendered only when that tab is active --}}
@foreach ($featureTabs ?? [] as $featureTab)
    @if ($activeTab == $featureTab['key'])
        <div id="{{ $featureTab['key'] }}-tab">{!! $featureTabBody !!}</div>
    @endif
@endforeach

{{-- the edit dialog is the users/{id}/edit form itself (UserController::userEditDialog) --}}
@if ($canEdit && ! empty($editDialog))
    {!! $editDialog !!}
@endif
