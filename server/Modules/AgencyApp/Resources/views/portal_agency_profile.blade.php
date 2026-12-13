@include('agencyapp::partials.agency-profile-page', [
    'backUrl' => $backUrl,
    'phone' => trim(($agency->phone_code ?? '') . ($agency->phone ?? '')) ?: 'N/A',
    'showAudit' => false,
    'showsMoney' => false,
    'showGifts' => false,
    'ownerPath' => '/users/profile/',
    'userUrlFor' => $userUrlFor,
])
