<?php

namespace Modules\AgencyApp\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use App\Models\User;

class UserTarget extends Model
{

    protected $table = 'user_target';

    protected $guarded = [];

    /** the diamonds are BIGINT and the dollars DECIMAL(15,2) since 2026-11-17: read as the numbers they were read as before (a decimal comes as a string) */
    protected $casts = [
        'extras' => 'json',
        'target_diamonds' => 'integer',
        'user_diamonds' => 'integer',
        'next_diamond' => 'integer',
        'target_usd' => 'float',
        'user_obtain' => 'float',
        'agency_obtain' => 'float',
    ];

    public function scopeOfAgency($q)
    {
        $user = Auth::user();
        // Auth::user() reads the default (web) guard while these grids run under
        // the admin guard, so it can legitimately be null here — and isRole()
        // only exists on Admin. Verified: calling this scope with no web-guard
        // user is a fatal Error.
        if ($user?->isRole('agency')) {
            $q->whereNotNull('agency_id')->where('agency_id', '=', @$user->agency_id);
        }
    }

    public function agency()
    {
        return $this->belongsTo(Agency::class, 'agency_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
