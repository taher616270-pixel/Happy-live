<?php

return [
    // the URL scheme the app registers for the return of an OAuth sign-in (iOS APP_URL_SCHEME, the Android callback activity)
    'social_scheme' => env('SOCIAL_LOGIN_APP_SCHEME', 'appgo'),
];
