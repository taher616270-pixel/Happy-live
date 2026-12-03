<?php

// the relations this feature adds to models that do not know it (Model::resolveRelationUsing from its provider), as the base sees them while
// the feature is off: "nothing related". model => name => one|many. Read by App\Support\NullRelations\NullRelations.
return [
    'App\\Models\\Admin' => [
        'agency' => 'one',
    ],
    'App\\Models\\User' => [
        'agency' => 'one',
        'giftLogs' => 'many',
        'giftLogsSender' => 'many',
        'myGifts' => 'many',
    ],
    'Modules\\Gifts\\Entities\\Gift' => [
        'achievement' => 'one',
        'moments' => 'one',
        'vip' => 'one',
    ],
    'Modules\\Gifts\\Entities\\GiftLog' => [
        'agency' => 'one',
        'cp' => 'one',
        'cps' => 'one',
        'moment' => 'one',
    ],
];
