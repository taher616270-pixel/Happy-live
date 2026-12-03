<?php

// the relations this feature adds to models that do not know it (Model::resolveRelationUsing from its provider), as the base sees them while
// the feature is off: "nothing related". model => name => one|many. Read by App\Support\NullRelations\NullRelations.
return [
    'App\\Models\\Admin' => [
        'agency' => 'one',
    ],
    'Modules\\Wallet\\Entities\\CoinLog' => [
        'coin' => 'one',
    ],
    'Modules\\Wallet\\Entities\\Charge' => [
        'agency' => 'one',
        'bd' => 'one',
        'countryAccount' => 'one',
        'receiverAgency' => 'one',
        'receiverCountryAccount' => 'one',
        'receiverSubAdmin' => 'one',
        'receiverSubCountry' => 'one',
        'receiverSubRegion' => 'one',
        'receiverage' => 'one',
        'receiveragency' => 'one',
        'regionAccount' => 'one',
        'returnCharge' => 'one',
        'senderAgency' => 'one',
        'subCountryAccount' => 'one',
        'subRegionAccount' => 'one',
    ],
    'App\\Models\\User' => [
        'agency' => 'one',
        'charges' => 'many',
        'coinLogs' => 'many',
    ],
];
