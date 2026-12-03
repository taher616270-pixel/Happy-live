{{-- The profile of an app user in the tenant and feature portals (kit): the profile header (photo, name, the display id and the lines features add through ProfileFacts, the
     balances as its stat strip, the levels and the rows features add through PanelSlots 'profile.row'; Back and Edit as its actions) over a tab strip, and
     the body of the ONE active tab (?tab=<key>). The tabs are the features' (ProfileTabs, surfaces portal-profile / portal-profile-manager) and the
     base's own two (the charge reports, the credit log) - all of it decided by App\Admin\Support\PortalProfile.
     Variables: $user, $profilePortalPrefix (a registered panel's segment), $backUrl (optional; else the page the user came from, else the portal's users). --}}
@php
    $admin = \Encore\Admin\Facades\Admin::user();
    $tabs = \App\Admin\Support\PortalProfile::tabs($profilePortalPrefix, $user, $admin);
    $activeTab = \App\Admin\Support\PortalProfile::active($tabs, request('tab'), $profilePortalPrefix);
    // a portal may have no user edit form (its registration says profile.editable = false); the others' is the portal's own (the users resource: PortalUsersController@edit)
    $editUrl = \App\Http\Middleware\AuthenticateWeb::portalProfile($profilePortalPrefix)['editable'] && ($admin->can('edit-users') || $admin->can('*')) ? url($profilePortalPrefix . '/users/' . $user->id . '/edit') : null;
    $stats = collect(\App\Admin\Support\PanelSlots::all('profile.stat'))->sortBy(fn ($s) => $s['order'] ?? 100)->filter(fn ($s) => ! isset($s['visible']) || ($s['visible'])($user))->map(fn ($s) => [__($s['label']), ($s['value'])($user)])->values()->all();
    $rows = collect(\App\Admin\Support\PanelSlots::all('profile.row'))->sortBy(fn ($r) => $r['order'] ?? 100)->filter(fn ($r) => ! isset($r['visible']) || ($r['visible'])());
@endphp
@if ($errors->any())
    <x-panel.alert tone="danger">{{ $errors->first('msg') ?: $errors->first() }}</x-panel.alert>
@endif
<x-panel.profile-header :title="$user?->name ?? ''" :avatar="getImagePath(\App\Support\Avatar::of($user))" :covers="\App\Admin\Support\ProfileFacts::covers($user, 'portal-profile')"
    :number="$user?->id" :identity="\App\Admin\Support\ProfileFacts::identity($user, 'portal-profile')"
    :meta="\App\Admin\Support\ProfileFacts::meta($user, 'portal-profile')"
    :stats="$stats">
    <x-slot:meta-items>
        @foreach ($rows as $row)
            @php($rowHtml = ($row['html'])($user))
            @if (empty($row['plain']) || $rowHtml !== '')
                <span>{{ __($row['label']) }}{{ ! empty($row['plain']) ? '' : ':' }} {!! $rowHtml !!}</span>
            @endif
        @endforeach
    </x-slot:meta-items>
    <x-slot:actions>
        <a href="{{ $backUrl ?? (session('back_url') ?: url($profilePortalPrefix . '/users')) }}" class="pnl-btn pnl-btn--secondary"><i class="fa fa-arrow-left pnl-flip" aria-hidden="true"></i><span>{{ __('Go Back') }}</span></a>
        @if ($editUrl)
            <a href="{{ $editUrl }}" class="pnl-btn pnl-btn--primary"><i class="fa fa-pencil" aria-hidden="true"></i><span>{{ __('edit') }}</span></a>
        @endif
    </x-slot:actions>
</x-panel.profile-header>
<x-panel.tabs :label="$user?->name">
    @foreach ($tabs as $key => $tab)
        <x-panel.tab :href="'?tab=' . $key" :active="$activeTab === $key" data-pjax>{{ $tab['label'] }}</x-panel.tab>
    @endforeach
</x-panel.tabs>

{!! ($tabs[$activeTab]['render'])($user, request()) !!}
