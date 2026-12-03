<?php

namespace Modules\Profile\Repositories;

use Modules\Profile\Entities\Profile;
use App\Models\User;

class ProfileRepository
{
    protected $profile;
    protected $user;

    public function __construct(Profile $profile, User $user)
    {
        $this->profile = $profile;
        $this->user = $user;
    }


    public function updateUser($user, $data)
    {
        $user->update($data);
        return $user;
    }


    public function updateAvatar($profile, $imagePath)
    {
        $profile->avatar = $imagePath;
        $profile->save();
        return $profile;
    }
}
