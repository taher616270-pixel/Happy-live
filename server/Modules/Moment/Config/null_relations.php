<?php

// the relations this feature adds to models that do not know it (Model::resolveRelationUsing from its provider), as the base sees them while
// the feature is off: "nothing related". model => name => one|many. Read by App\Support\NullRelations\NullRelations.
return [
    'App\\Models\\User' => [
        'images' => 'many',
        'momentUserGift' => 'many',
        'moment_comments' => 'many',
        'moment_likes' => 'many',
        'moments' => 'many',
    ],
];
