{{-- The gifts feature's tab of the admin user profile (was the base's #gift-log-tab, GX1 #1228). The profile screen supplies the
     #gift-log-tab wrapper and renders this only when the tab is the active one. The markup is the shared gifts::partials.gift_log. --}}
@php
    // The agency the tab is narrowed to. Its NAME is shown only when it is one of this user's own agencies (the current one, or one the user
    // joined): any other id is a bare number, so the select cannot be used to look up another country's agencies.
    $filterAgencyId = \Modules\Gifts\Support\ProfileGiftTab::agencyId();
    // the agencies feature answers with the name (null without it, or when the agency is not his)
    $filterAgencyName = $filterAgencyId
        ? \App\Support\FeatureCalls::call('agency.member_name', null, (int) $user->id, (int) ($user->agency_id ?? 0), (int) $filterAgencyId)
        : null;
@endphp
@include('gifts::partials.gift_log', [
    'formAction' => url('admin/users/' . $user->id),
    'resetUrl' => url('admin/users/' . $user->id . '?tab=gift-log&gift_type=' . $giftType),
    'pjax' => false,
    'agencyFilter' => false,
    'richGift' => true,
    'filterAgencyId' => $filterAgencyId,
    'filterAgencyName' => $filterAgencyName,
    'links' => [
        'user' => fn ($id) => url('admin/users/' . $id),
        'gift' => fn ($gift) => url('admin/gifts/' . @$gift->id),
        'agency' => fn ($id) => url('admin/agencies/' . $id),
    ],
])
