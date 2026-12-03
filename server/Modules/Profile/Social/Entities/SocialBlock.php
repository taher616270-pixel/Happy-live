<?php

namespace Modules\Profile\Social\Entities;

use Illuminate\Database\Eloquent\Model;

/** user_id blocked from_uid: neither opens the other's profile, no follow stays between them (status 1: on) */
class SocialBlock extends Model
{
    protected $table = 'social_blocks';

    protected $guarded = [];
}
