<?php

// the relations this feature adds to models that do not know it (Model::resolveRelationUsing from its provider), as the base sees them while
// the feature is off: "nothing related". model => name => one|many. Read by App\Support\NullRelations\NullRelations.
return [
    'Modules\\Gifts\\Entities\\GiftLog' => [
        'room' => 'one',
        'roomOwner' => 'one',
    ],
    'Modules\\Profile\\PersonalData\\Entities\\Country' => [
        'rooms' => 'many',
    ],
    'App\\Models\\User' => [
        'UserVip' => 'one',
        'UserliveTime' => 'many',
        'chatSetting' => 'one',
        'enabledMedals' => 'many',
        'family' => 'one',
        'following' => 'many',
        'friends' => 'many',
        'liveTime' => 'many',
        'liveTimes' => 'many',
        'myroom' => 'one',
        'nowAudioRoom' => 'one',
        'nowRoom' => 'one',
        'nowRoomOwner' => 'one',
        'ownerAudioRoom' => 'one',
        'ownerRoom' => 'one',
        'packs' => 'many',
        'profile' => 'one',
        'room' => 'one',
        'roomVisitors' => 'many',
        'rooms' => 'many',
        'userDataSetting' => 'one',
    ],
    'Modules\\VoiceRooms\\Entities\\Room' => [
        'backgroundImage' => 'one',
        'boxUse' => 'many',
        'game' => 'one',
        'gifts' => 'many',
        'lastPk' => 'one',
        'lastPkSession' => 'one',
        'pks' => 'many',
        'taskStream' => 'one',
        'taskStreamRoom' => 'one',
        'topUserGift' => 'one',
    ],
];
