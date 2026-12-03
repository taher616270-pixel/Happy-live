<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Android App Links
    |--------------------------------------------------------------------------
    |
    | Served at /.well-known/assetlinks.json by AssetLinksController.
    |
    | Both values are per-installation: the package name of the app THIS
    | deployment ships, and the SHA-256 fingerprint of the certificate that app
    | is signed with. They used to be a committed static file, so every buyer's
    | domain published OUR package name and OUR signing fingerprint. That file
    | is a statement — "this app may handle every URL on this host" — so on a
    | buyer's domain it vouched for our build while leaving their own app
    | unlisted, and their deep links never auto-verified.
    |
    | There is deliberately no fallback value. A wrong assetlinks.json is worse
    | than a missing one, because a missing one simply means "no app claims this
    | domain" while a wrong one names the wrong app. Leave either key unset and
    | the route answers 404.
    |
    | Play App Signing gives you two fingerprints (the upload key and the key
    | Google re-signs with). Comma-separate them; both are published.
    |
    */

    'android_package' => env('ANDROID_APP_PACKAGE'),

    'android_cert_fingerprints' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('ANDROID_APP_CERT_SHA256', ''))),
        static fn (string $fingerprint): bool => $fingerprint !== ''
    )),

];
