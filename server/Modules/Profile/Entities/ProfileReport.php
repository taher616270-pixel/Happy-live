<?php

namespace Modules\Profile\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** a report one person filed against another from the other's profile */
class ProfileReport extends Model
{
    protected $table = 'f_profile__reports';

    /** the kinds the report dialog offers (the app sends the key, the panel and the app translate it) */
    public const TYPES = ['functional_problem', 'suggestion', 'recharge', 'other'];

    public const DETAILS_MIN = 10;

    public const DETAILS_MAX = 2000;

    protected $fillable = ['reporter_id', 'reported_user_id', 'type', 'details', 'image'];

    protected $casts = ['reporter_id' => 'integer', 'reported_user_id' => 'integer'];

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }
}
