<?php

// the relations this feature adds to models that do not know it (Model::resolveRelationUsing from its provider), as the base sees them while
// the feature is off: "nothing related". model => name => one|many. Read by App\Support\NullRelations\NullRelations.
return [
    'App\\Models\\User' => [
        'family' => 'one',
        'familyType' => 'one',
        'activeFamilyUser' => 'one',
        'hasFamily' => 'one',
        'user_family' => 'one',
    ],
];
