<?php

// The relations this feature adds to other models, answered as "nothing related" while the feature is off: model =>
// name => one|many. Read by App\Support\NullRelations\NullRelations.
return [
    'App\\Models\\User' => [
        'coinGameUser' => 'many',
        'gamePercentage' => 'one',
        'nowGame' => 'one',
    ],
];
