{{-- Admin portal: the shared notification list, with this portal's link enum, click handler and "unknown" label. --}}
@include('panel.partials.notification-list', ['linkEnum' => \App\Admin\Support\AdminNotificationLinks::class, 'clickHandler' => 'handleNotificationClick', 'unknownKey' => 'Unknown'])
