<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Feature channel
    |--------------------------------------------------------------------------
    |
    | release (default): a feature module is trusted only with the signature of a release (signature.json); a module that carries only
    | a dev signature (signature.dev.json) is unsigned and is switched off.
    | dev: the dev signature of a build in progress (signature.dev.json) is trusted too. Set FEATURES_CHANNEL=dev on the team's test
    | server only; every other value is read as release.
    |
    */
    'channel' => env('FEATURES_CHANNEL', 'release'),

    /*
    | The folder feature:install, :upgrade, :remove and :verify read the modules from. Empty = Modules/ of this application. Only a test sets it
    | (a throw-away folder with a fixture feature in it, so a test of the commands needs no real feature).
    */
    'modules_path' => null,

    /*
    | A feature whose `requires` (or `conflicts`) names a version (gifts@^1.4) that the feature on disk does not meet: false (default) = the registry only says it
    | (appgo:watch-disk, the features page, feature:cache); true = the feature is left out at boot (and what needs it), the app boots without it. A violation of
    | app/Features/requires-known-violations.json is only said, with the switch on as well. Turned on once that list is empty on every server tree, in a commit of
    | its own.
    | Flipping it: the frozen registry (bootstrap/cache/features.php) remembers the value it was made with and is read again when the value differs, so the change
    | is seen at once; run `php artisan feature:cache` after it anyway to freeze the new answer. Emergency way back: set it to false, deploy, `php artisan feature:cache`
    | (docs/REQUIRES-VERSIONS.md).
    */
    'enforce_requires_versions' => false,

];
