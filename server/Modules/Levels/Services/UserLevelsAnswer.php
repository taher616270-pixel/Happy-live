<?php

namespace Modules\Levels\Services;

/** The answer of GET user-levels: the gift level card and the levels the add-ons add. Moved as it was from the base UserService. */
class UserLevelsAnswer
{
    public function userChargeLevel($user)
    {
        $data = ['gift_level' => \Modules\Levels\Support\LevelCenter::v2($user)];

        // the levels the installed add-ons add (the charge ladder): without them the keys are not there at all
        $data += \App\Support\UserPayload::extras(null, 'users_level', $user);

        return $data;
    }
}
