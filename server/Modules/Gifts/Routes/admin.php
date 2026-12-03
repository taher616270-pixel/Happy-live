<?php

// The URLs of this feature's dashboard cards (until 2026-10-27 rows of the base config/portal_screens.php): same uris, names and middleware.
\App\Admin\Support\DashboardCardRoutes::register([
    ['statistics/top-sender', 'topSender'],
    ['statistics/top-receiver', 'topReceiver'],
]);
