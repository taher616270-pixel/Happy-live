{{-- The platform panel's notification bell: the shared bell with this panel's data (panel/partials/notification-bell). --}}
@include('panel.partials.notification-bell', [
    'api' => [
        'countUrl' => admin_url('notifications/count'),
        'listUrl' => admin_url('notifications/list'),
        'markReadUrl' => admin_url('notifications/mark-all-read'),
        // the panel prefix is ADMIN_ROUTE_PREFIX-driven: spelling "/admin/..." in a static asset 404s on a renamed install
        'markAsReadUrl' => admin_url('notifications/mark-as-read'),
        'showUrl' => admin_url('notifications'),
        'saveFcmTokenUrl' => admin_url('save-fcm-token'),
        'ignoreTypes' => \App\Services\Notifications\AdminNotificationTypes::lockedKeysOf((int) \Encore\Admin\Facades\Admin::user()?->id),
        // the browser side of Firebase Web Push: the service worker (it caches nothing) and the scope it controls
        'webPush' => ['sw' => asset('pwa-sw.js'), 'scope' => rtrim((string) parse_url(admin_url('/'), PHP_URL_PATH), '/') . '/', 'configured' => \App\Services\Notifications\AdminWebPush::configured()],
    ],
    // the bell is live through Firebase Web Push, not a realtime server: no channel. A type this staff member switched off (My notification
    // settings) is not drawn when it arrives live
    'realtime' => null,
    'gridUrl' => route('admin.notifications.grid'),
    'settingsUrl' => admin_url('my-notifications'),
    'firebase' => 'js/firebase-notification.js',
])
