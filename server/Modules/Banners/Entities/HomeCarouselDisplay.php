<?php

namespace Modules\Banners\Entities;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Banners\Support\Placements;

class HomeCarouselDisplay extends Model
{
    use HasFactory;

    protected $table = 'home_carousel_displays';

    protected $fillable = [
        'home_carousel_id',
        'display_type',
        'created_at',
        'end_at',
        'duration',
        'duration_unit',
        'status',
        'booked_country_id',
    ];

    protected $dates = [
        'created_at',
        'end_at',
    ];

    public function carousel()
    {
        return $this->belongsTo(HomeCarousel::class, 'home_carousel_id');
    }

    /** when the placement ends: its start plus its duration in its unit (null for a lifetime one), never more than 12 years out */
    private static function endAtFor(self $model): ?Carbon
    {
        // the panel posts the duration as text: Carbon takes a number
        $end = Placements::endAt((string) $model->duration_unit, (int) $model->duration, $model->created_at ?? Carbon::now());

        return $end === null ? null : Placements::ceiling($end);
    }

    protected static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->created_at = $model->created_at ?? Carbon::now();
            $model->end_at = self::endAtFor($model);
        });

        self::updating(function ($model) {
            if ($model->isDirty(['duration', 'duration_unit'])) {
                $model->end_at = self::endAtFor($model);
            }
            if ($model->cutsARunningPaidPlacement()) {
                return false;
            }
        });

        self::deleting(function ($model) {
            if ($model->isPaidAndRunning()) {
                return false;
            }
        });
    }

    /** whether a country paid for this placement and it is still running (see HomeCarousel::paidRunningPlacements) */
    public function isPaidAndRunning(): bool
    {
        return $this->carousel !== null && in_array($this->display_type, $this->carousel->paidRunningPlacements(), true);
    }

    /** an update that switches a running paid placement off, gives it no end or an earlier one */
    private function cutsARunningPaidPlacement(): bool
    {
        if (! $this->isPaidAndRunning()) {
            return false;
        }
        if ($this->isDirty('status') && ! (int) $this->status) {
            return true;
        }
        if (! $this->isDirty('end_at')) {
            return false;
        }
        $was = $this->getOriginal('end_at');
        if ($this->end_at === null || ($was !== null && Carbon::parse($this->end_at)->lessThan(Carbon::parse($was)))) {
            return true;
        }

        // an end that was none (a placement for good) or later can still be set to an end that comes before what the country paid for
        $paidUntil = $this->carousel->paidUntilByPlacement(true)[$this->display_type] ?? null;

        return $paidUntil !== null && Carbon::parse($this->end_at)->lessThan($paidUntil);
    }
}
