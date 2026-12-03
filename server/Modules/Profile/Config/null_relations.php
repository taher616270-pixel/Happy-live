<?php

// the relations this feature adds to models, as the base sees them while the feature is off: nothing related. model => name => one|many.
return [
    'App\\Models\\User' => [
        'images' => 'many',
        'profile' => 'one',
        'followedByAuthUser' => 'one',
        'followerByAuthUser' => 'one',
        'followers' => 'many',
        'followerss' => 'many',
        'following' => 'many',
        'profileVisits' => 'many',
    ],
];
