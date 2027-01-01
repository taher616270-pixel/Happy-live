<?php

namespace Modules\Vip\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\VipPrivilege;

class OVip extends Model
{

    protected $table = 'o_vips';

    protected $fillable = [
        'name',
        'level',
        'price',
        'exp',
        'expire',
        'img',
        'bg_color',
        'gold_color',
        'gold_light_color',
        'chat_pin_limit',
    ];

    public function privilegs()
    {
        // only the kinds somebody registers: a kind whose feature is off or removed is not on the level for anything that reads it
        return $this->belongsToMany(VipPrivilege::class, 'vip_prev', 'o_vip_id', 'o_vip_privilege_id', 'id', 'id')->whereIn('vip_privileges.type', \Modules\Vip\Support\Privileges\PrivilegeKinds::types());
    }


    /** the kinds a user of this level gets: the ones the admin picked that are still registered, plus the ones every level has (the VIP icon) */
    public function privilegeTypes(): array
    {
        $picked = $this->privilegs->pluck('type')->filter()->map(fn ($t) => (int) $t);
        $always = collect(\Modules\Vip\Support\Privileges\PrivilegeKinds::all())->filter(fn (array $d) => $d['default'] ?? false)->keys();

        return $picked->merge($always)->unique()->values()->all();
    }

    public function waresOvip()
    {
        // get_type 1 = exclusive VIP-only ware; 4/6 = a store item this
        // level points to instead of a duplicate copy (owner decision,
        // voice-room/meow-live-backend#329).
        return $this->hasMany(app(\Modules\Vip\Contracts\VipWares::class)->modelClass(), 'level', 'level')
            ->whereIn('get_type', [1, 4, 6])
            ->where('enable', 1)
            ->where('is_active_for_vip', 1);
    }

    public function wareIcon()
    {
        return $this->hasOne(app(\Modules\Vip\Contracts\VipWares::class)->modelClass(), 'level', 'level')
            ->where('type', 12)
            ->where('get_type', 1);
    }

    public function wares()
    {
        return $this->hasMany(app(\Modules\Vip\Contracts\VipWares::class)->modelClass(), 'level', 'level');
    }

    protected static function boot()
    {
        parent::boot();

        // #425/#424: a VIP level always has a duration (1 day or more per unit). Checked
        // when the row is new or its `expire` changes, so a legacy row can still be
        // renamed or re-priced without being forced to take a duration first.
        static::saving(function ($vip) {
            if ((! $vip->exists || $vip->isDirty('expire')) && ! \App\Support\DayCount::isValidDays($vip->expire)) {
                throw new \App\Exceptions\InvalidDurationException('A VIP level needs a duration of at least 1 day; got expire=' . json_encode($vip->expire) . '.');
            }
        });

        self::deleting(function ($oVip) {
            $wares = $oVip->wares;

            // get_type 1 = an exclusive ware this VIP level owns outright -
            // deleting the level deletes it too, same as always. get_type
            // 4/6 = a REAL store item this level only points to (owner
            // decision, voice-room/meow-live-backend#329, via the "link an
            // existing item" tool) - deleting the level must never delete
            // the store item itself; it is unlinked instead, further down.
            $exclusiveWares = $wares->filter(fn ($ware) => (int) $ware->get_type === 1);
            $linkedStoreWares = $wares->filter(fn ($ware) => (int) $ware->get_type !== 1);


            // No transaction here on purpose: this closure runs INSIDE
            // Eloquent's own fireModelEvent('deleting'), which itself runs
            // INSIDE Model::delete() - a transaction opened and committed
            // here closes BEFORE the actual `DELETE FROM o_vips` statement
            // that follows it. A later failure in that statement (or a
            // downstream listener) then reported the whole delete as
            // refused while the wares/privileges mutation had already
            // committed for real (#HIGH-2, 2026-09-24: ovip survived, ware
            // did not). delete() below wraps the ENTIRE call - this mutation
            // included - in one transaction instead.
            $oVip->privilegs()->detach();

            // wares()->forceDelete() was a mass delete on the query
            // builder - zero Eloquent events, so WareObserver::deleting()
            // never ran and a ware still given as a prize
            // was wiped anyway, bypassing every delete guard at once
            // (#HIGH-2). each->delete() runs delete() per model, the
            // same choke point every other delete path goes through.
            $exclusiveWares->each->delete();

            // Unlink, not delete: the store item survives exactly as it was
            // for sale before this level pointed to it.
            foreach ($linkedStoreWares as $ware) {
                $ware->update(['level' => null, 'is_active_for_vip' => 0]);
            }
        });

        // The level's own two pictures go once the delete has COMMITTED, never before: the delete is refused or rolled back by a later listener
        // or a failing step often enough, and a picture wiped ahead of that is lost with the row still there. The form of a delete has no file
        // field (OVipController::form()), so nothing else removes them. A failure of the wipe is logged and never reaches the admin: the row is
        // already gone.
        static::deleted(function ($oVip) {
            // only what the panel's own upload could have written (a value of another feature's folder, or a path that climbs out of the upload
            // folders, is no picture of the level)
            $paths = \Modules\Vip\Support\LevelPictures::uploadsAmong([$oVip->getRawOriginal('img'), $oVip->getRawOriginal('background_img')]);
            if ($paths === []) {
                return;
            }

            \App\Support\AfterCommit::guarded(
                fn () => \Illuminate\Support\Facades\Storage::disk(config('admin.upload.disk'))->delete($paths),
                'VIP level deleted but its pictures were not removed',
                ['o_vip_id' => $oVip->getKey(), 'paths' => $paths]
            );
        });
    }

    /**
     * Wraps the WHOLE delete - the pre-check above, the wares/privileges
     * mutation, and the actual `o_vips` row delete - in one transaction, so
     * any failure anywhere in that chain rolls back everything instead of
     * leaving the wares gone and the o_vips row (or vice versa) behind.
     */
    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }
}
