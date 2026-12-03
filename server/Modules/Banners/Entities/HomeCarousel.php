<?php

namespace Modules\Banners\Entities;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Banners\Support\Placements;

class HomeCarousel extends Model
{
    protected $table = 'home_carousels';

    protected $guarded = [];

    protected $attributes = ['input' => 0, 'type' => 'normal'];


    public function countryRows(): HasMany
    {
        return $this->hasMany(BannerCountry::class, 'home_carousel_id');
    }

    /** @param Builder<HomeCarousel> $query the banners shown in this country */
    public function scopeShownInCountry(Builder $query, int $countryId): Builder
    {
        return $query->whereHas('countryRows', fn ($rows) => $rows->where('country_id', $countryId));
    }

    /** @param Builder<HomeCarousel> $query the banners that are also shown in some other country */
    public function scopeShownBeyondCountry(Builder $query, int $countryId): Builder
    {
        return $query->whereHas('countryRows', fn ($rows) => $rows->where('country_id', '!=', $countryId));
    }

    /** @return list<int> */
    public function getCountryIdsAttribute(): array
    {
        return $this->countryRows->pluck('country_id')->map(fn ($id) => (int) $id)->all();
    }

    /** the panel form posts country_ids; the rows of banner_country are written by setCountries(), so the field is not a column */
    protected function setCountryIdsAttribute($value): void
    {
    }

    /** @param list<int|string> $ids */
    public function setCountries(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));

        $this->countryRows()->whereNotIn('country_id', $ids)->delete();
        foreach (array_diff($ids, $this->countryRows()->pluck('country_id')->map(fn ($id) => (int) $id)->all()) as $id) {
            $this->countryRows()->create(['country_id' => $id]);
        }
        $this->unsetRelation('countryRows');
    }

    public function addCountry(int $countryId): void
    {
        $this->countryRows()->firstOrCreate(['country_id' => $countryId]);
        $this->unsetRelation('countryRows');
    }

    protected static function boot()
    {
        parent::boot();

        // the requests of a banner are deleted with it by the database (cascade): one that is waiting and was paid for must be decided
        // before the banner can go, or its coins would vanish with it. A placement a country paid for that is
        // still running goes with it too: it is not deleted from under the country
        self::deleting(function ($model) {
            if ($model->deletionRefusal() !== null) {
                return false;
            }
        });

        // a banner that carries a running paid placement is not switched off, from any screen (the app lists only enabled banners)
        self::updating(function ($model) {
            if ($model->isDirty('enable') && (int) $model->getOriginal('enable') === 1 && ! (int) $model->enable && $model->paidRunningPlacements() !== []) {
                return false;
            }
        });
    }

    /**
     * Why this banner cannot be deleted now (null when it can): a request that is waiting and was paid for, or a placement a country paid
     * for that is still running. The delete of a panel form asks this BEFORE it removes the image file (Form::destroy deletes the files
     * first and the row after), so a refused delete leaves the banner whole.
     */
    public function deletionRefusal(): ?string
    {
        if (BannerRequest::where('home_carousel_id', $this->getKey())->where('status', 'pending')->where('coins_deducted', '>', 0)->exists()) {
            return __('A country paid for this banner and its request is waiting: decide the request first, then delete the banner.');
        }
        $paid = $this->paidRunningPlacements();
        if ($paid !== []) {
            $labels = Placements::labels();

            return __('A country paid for :placements and it is still running: the banner cannot be deleted.', [
                'placements' => implode(', ', array_map(fn ($type) => $labels[$type] ?? $type, $paid)),
            ]);
        }

        return null;
    }

    /**
     * The refusal for a delete request that names banners as the panel sends them ("5" or "5,9"; any other shape is refused): the first banner that cannot go, so
     * that nothing at all is deleted (not the other banners, not any image file).
     */
    public static function refusalToDeleteAny(string $ids): ?string
    {
        $tokens = array_values(array_filter(array_map('trim', explode(',', $ids)), fn ($id) => $id !== ''));

        // MySQL reads "969abc", "+972", "973.0" or "974e0" as an id: a token that is not plain digits is not left to its mercy
        foreach ($tokens as $id) {
            if (! ctype_digit($id)) {
                return __('The banner to delete could not be identified: nothing was deleted.');
            }
        }

        // All or nothing: the panel deletes the list one id at a time and stops at the first it cannot find, so a banner named twice
        // (5,5,6 - or 5,05) or one that does not exist used to delete some of the list and leave the rest. Such a list is refused whole.
        $numbers = array_map('intval', $tokens);
        if (count($numbers) !== count(array_unique($numbers)) || ($numbers !== [] && static::whereIn('id', $numbers)->count() !== count($numbers))) {
            return __('The list of banners to delete names a banner twice or one that does not exist: nothing was deleted.');
        }

        foreach ($numbers as $id) {
            if (($why = static::find($id)?->deletionRefusal()) !== null) {
                return $why;
            }
        }

        return null;
    }

    public function displays()
    {
        return $this->hasMany(HomeCarouselDisplay::class, 'home_carousel_id');
    }

    /**
     * @return list<string> the placements a country paid for (an approved request) that are still running: an edit of the banner may
     *                      lengthen them, never shorten, switch off or remove them. What a request paid for ends at its paid_until
     *                      (written when it was approved: the end of the placement it put on show; for a row that has none, the
     *                      decision plus the request's hours, the shortest it can be). A placement is protected while that has not
     *                      passed and it has not ended itself: a request approved long ago protects nothing, whatever the admin put
     *                      in the same placement since.
     */
    public function paidRunningPlacements(): array
    {
        $paidUntil = $this->paidUntilByPlacement();
        if ($paidUntil === []) {
            return [];
        }

        return $this->displays()->whereIn('display_type', array_keys($paidUntil))->get(['display_type', 'end_at'])
            ->filter(fn ($display) => $paidUntil[$display->display_type]->isFuture() && (! $display->end_at || Carbon::parse($display->end_at)->isFuture()))
            ->pluck('display_type')->values()->all();
    }

    /**
     * @param  bool  $recordedOnly  only the requests that have their paid_until written (not the decision-plus-hours estimate of an older row, which is a second off the end an approval writes)
     * @return array<string, Carbon> per placement, the latest end of what the approved requests of this banner paid for
     */
    public function paidUntilByPlacement(bool $recordedOnly = false): array
    {
        $paidUntil = [];
        foreach (BannerRequest::where('home_carousel_id', $this->getKey())->where('status', 'approved')->when($recordedOnly, fn ($query) => $query->whereNotNull('paid_until'))->get(['notes', 'hours', 'decided_at', 'updated_at', 'paid_until']) as $request) {
            $type = preg_replace('/^display_/', '', (string) $request->notes);
            $until = $request->paid_until
                ? Carbon::parse($request->paid_until)
                : Carbon::parse($request->decided_at ?? $request->updated_at ?? now())->addHours((int) ($request->hours ?? 1));
            if (! isset($paidUntil[$type]) || $until->greaterThan($paidUntil[$type])) {
                $paidUntil[$type] = $until;
            }
        }

        return $paidUntil;
    }

    /** the placements, comma separated, from the displays rows */
    protected function getDisplayAtAttribute()
    {
        return implode(',', $this->displays->pluck('display_type')->toArray());
    }

    /**
     * The banner form and the country screen post a display_at field; the placements are rows of home_carousel_displays (the form
     * saves them there), so the field is not stored anywhere.
     */
    protected function setDisplayAtAttribute($value): void
    {
    }
}
