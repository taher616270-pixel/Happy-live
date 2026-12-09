@include('agencyapp::partials.agency-profile-page', [
    'backUrl' => route('admin.agencies.index'),
    'phone' => $agency->phone ?? 'N/A',
    'showAudit' => true,
    'showsMoney' => true,
    'showGifts' => true,
    'userUrlFor' => fn ($u) => $u ? route('admin.users.show', $u->id) : '#',
])
