<?php

namespace Modules\Banners\Entities;

use Illuminate\Database\Eloquent\Model;
use App\Models\AdminUser;

class BannerRequest extends Model
{
    // Entity naming is class-level only: the physical table kept its original
    // name (renaming a table in use is a data migration, out of scope). Without
    // this, Laravel infers `country_banner_requests` — which does not exist —
    // and every banner request page 500s.
    protected $table = 'superadmin_banner_requests';

    // created_at is mass-assignable because resending a rejected banner
    // request REUSES the row: processResendRequest() resets status, rewrites
    // coins_deducted and stamps created_at = now(), and getLatestBannerRequest()
    // picks the row back up with latest(), which orders by created_at. Outside
    // $fillable the stamp was dropped in silence, so a resent request kept
    // sorting under its original date and "latest" returned the wrong row once
    // a banner had more than one request from the same country account.
    //
    // This makes the current design work; it is not the design I would pick.
    // Recycling the row already destroys the previous attempt's status and
    // amount, so the creation date is not the only history being lost -- a
    // resend should INSERT a new request, which would make latest() correct by
    // construction and keep one auditable row per attempt per debit. That is a
    // change to CountryPortalHomeCarouselController / CountryHomeCarouselController, not to this entity.
    protected $fillable = [
        'user_id', 'home_carousel_id', 'coins_deducted', 'status', 'notes', 'hours', 'created_at',
        'paid_round', 'payer_type', 'payer_id', 'decided_at', 'decided_by_id', 'paid_until',
    ];

    /**
     * A request that is waiting and was paid for owes its payer an answer: deleting it would make the record of what was paid disappear before anybody decided it
     * (the delete from the generic grid action, and the cascade of a deleted banner, both end here or in HomeCarousel). It is decided
     * first (a rejection gives no coin back), and only then can it go.
     */
    protected static function booted()
    {
        static::deleting(function (self $request) {
            if ($request->status === 'pending' && (int) $request->coins_deducted > 0) {
                return false;
            }
        });
    }

    /** the admin account the request was filed under (a country or region manager) */
    public function requester()
    {
        return $this->belongsTo(AdminUser::class, 'user_id', 'id');
    }

    public function homeCarousel()
    {
        return $this->belongsTo(HomeCarousel::class, 'home_carousel_id');
    }
}
