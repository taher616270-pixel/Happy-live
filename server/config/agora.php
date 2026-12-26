<?php

return [
    // Agora RTC project (console.agora.io). The App ID is a public identifier
    // the app reads from /config/settings; the App Certificate is a server
    // secret used only to sign RTC tokens here and never leaves the server.
    // Set both in the hosting environment (EthioDeploy env vars):
    //   AGORA_APP_ID, AGORA_APP_CERTIFICATE
    'app_id' => env('AGORA_APP_ID', ''),
    'app_certificate' => env('AGORA_APP_CERTIFICATE', ''),
    // RTC token lifetime in seconds (privileges share it).
    'token_ttl' => (int) env('AGORA_TOKEN_TTL', 3600),
];
