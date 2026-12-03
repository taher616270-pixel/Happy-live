<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Excluded user ids (system / official account)
    |--------------------------------------------------------------------------
    | The official/system account keeps the app logo as its avatar and must
    | never get a generated letter avatar. Provide its user id(s) here (comma
    | separated in env LETTER_AVATAR_EXCLUDED_USER_IDS).
    */
    'excluded_user_ids' => array_filter(array_map(
        'intval',
        explode(',', (string) env('LETTER_AVATAR_EXCLUDED_USER_IDS', ''))
    )),

];
