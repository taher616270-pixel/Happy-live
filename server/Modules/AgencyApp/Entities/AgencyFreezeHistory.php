<?php

namespace Modules\AgencyApp\Entities;

use Illuminate\Database\Eloquent\Model;
use App\Models\Admin;

/**
 * voice-room/meow-live-backend#44: one row per is_frozen toggle
 * (AgencyController::addSavingLogic() for host agencies,
 * AppearChargerAgencyController::form()'s saving hook for shipping agencies
 * - both write the same `agencies` table). Append-only: never updated.
 */
class AgencyFreezeHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'agency_id',
        'admin_id',
        'frozen',
        'reason',
        'created_at',
    ];

    protected $casts = [
        'frozen' => 'boolean',
    ];

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }
}
