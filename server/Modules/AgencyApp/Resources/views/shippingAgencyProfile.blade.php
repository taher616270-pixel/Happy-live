@include('agencyapp::partials.shipping-agency-profile-page', [
    'backUrl' => url('admin/charge-agencies'),
    'exportUrl' => url('download-charge-agency-transactions/' . $agency->id),
    'ownerUrl' => url('admin/users/' . ($agency->owner->id ?? 0)),
    'withCoinLogs' => true,
    'showsMoney' => $showsMoney ?? false,
    'linkSenders' => true,
])
