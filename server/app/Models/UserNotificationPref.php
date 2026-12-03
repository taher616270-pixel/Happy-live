<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One notification type a user switched off (NT-1). A missing row means "on". */
class UserNotificationPref extends Model
{
    protected $table = 'user_notification_prefs';

    protected $guarded = [];

    protected $casts = ['enabled' => 'boolean'];
}
