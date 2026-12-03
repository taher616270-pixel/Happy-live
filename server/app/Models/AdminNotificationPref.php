<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One panel notification type a staff member switched OFF (only the off rows are stored). */
class AdminNotificationPref extends Model
{
    protected $table = 'admin_notification_prefs';

    protected $fillable = ['admin_id', 'type_key', 'enabled'];

    protected $casts = ['enabled' => 'boolean', 'admin_id' => 'integer'];
}
