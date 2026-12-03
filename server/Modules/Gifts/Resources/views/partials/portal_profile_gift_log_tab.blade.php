{{-- The gifts tab of the country / region / BD portals' user profile. The markup is the shared gifts::partials.gift_log.
     $profilePortalPrefix ('region' | 'country' | 'bd') comes from the calling controller (each portal serves only its own): the user links are
     {prefix}/users/profile/{id}, the same shape on all three; the agency link is the route '{prefix}.agency.profile' (Region's real path is
     region/profile-agency/{id}, so a hand-built path would 404 there - #233). --}}
@php
    $filterAgencyId = \Modules\Gifts\Support\ProfileGiftTab::agencyId();
    // the agencies feature answers with the name (null without it, or when the agency is not his)
    $filterAgencyName = $filterAgencyId
        ? \App\Support\FeatureCalls::call('agency.member_name', null, (int) $user->id, (int) ($user->agency_id ?? 0), (int) $filterAgencyId)
        : null;
@endphp
@include('gifts::partials.gift_log', [
    'formAction' => url($profilePortalPrefix . '/users/profile/' . $user->id),
    'resetUrl' => url($profilePortalPrefix . '/users/profile/' . $user->id . '?tab=gift-log&gift_type=' . $giftType),
    'pjax' => true,
    'context' => 'portal',
    'portalPrefix' => $profilePortalPrefix,
    'agencyFilter' => true,
    'richGift' => false,
    'filterAgencyId' => $filterAgencyId,
    'filterAgencyName' => $filterAgencyName,
    'links' => [
        'user' => fn ($id) => url($profilePortalPrefix . '/users/profile/' . $id),
        'gift' => null,
        'agency' => fn ($id) => route($profilePortalPrefix . '.agency.profile', ['id' => $id]),
    ],
])
