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

];
