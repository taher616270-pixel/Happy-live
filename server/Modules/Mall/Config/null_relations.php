<?php

// the relations this feature adds to models that do not know it (Model::resolveRelationUsing from its provider), as the base sees them while
// the feature is off: "nothing related". model => name => one|many. Read by App\Support\NullRelations\NullRelations.
return array (
  'App\\Models\\User' => 
  array (
    'activePack20' => 'one',
    'dress1' => 'one',
    'dress2' => 'one',
    'dress3' => 'one',
    'eligiblePacks' => 'many',
    'family' => 'one',
    'followPacks' => 'many',
    'packs' => 'many',
    'packsUser' => 'many',
    'profile' => 'one',
    'sendPacks' => 'many',
    'userPacks' => 'many',
    'userVip' => 'one',
    'ware' => 'one',
  ),
  'Modules\\Mall\\Models\\PackageReward' => 
  array (
    'badge' => 'one',
    'superPackage' => 'one',
    'vip' => 'one',
    'ware' => 'one',
  ),
);
