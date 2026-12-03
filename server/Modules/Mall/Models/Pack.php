<?php

namespace Modules\Mall\Models;

use App\Exceptions\InvalidDurationException;
use App\Models\Admin;
use App\Models\User;
use Modules\Mall\Traits\AutoReceiveType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pack extends Model
{
    use SoftDeletes, AutoReceiveType;

    protected $guarded = [];

    protected $dates = ['deleted_at'];

    /**
     * voice-room/meow-live-backend#420: the last line of defence for every
     * grant path (PackDuration is where the rule lives). A new pack must hold
     * its item for a finite time, and an edit must not turn a finite pack into
     * a permanent one. Rows that are ALREADY permanent (expire 0, or never
     * started with days 0) stay readable and usable: only the transition to
     * "forever" is refused, so first use of a legacy pack still works.
     */
    protected static function booted(): void
    {
        static::creating(function (self $pack) {
            \Modules\Mall\Support\PackDuration::assertNewPackIsFinite($pack->getAttributes());
        });

        static::updating(function (self $pack) {
            if (! $pack->isDirty(['expire', 'days'])) {
                return;
            }

            $wasForever = \Modules\Mall\Support\PackDuration::isForever($pack->getOriginal('expire'), $pack->getOriginal('days'));
            $nowForever = \Modules\Mall\Support\PackDuration::isForever($pack->expire, $pack->days);

            if (! $wasForever && $nowForever) {
                throw new InvalidDurationException('A pack with a duration cannot be edited into a permanent one.');
            }
        });
    }

    public function ware()
    {
        return $this->belongsTo(Ware::class, 'target_id');
    }

    /**
     * A pack that may be handed to another user (POST send_pack): unused, unopened (its clock has not started) and not a VIP's. The one
     * rule: PackRepository::UnusedPack and PackSender read it through this scope, the bag's `sendable` through isSendable() - same four
     * conditions, one place (a test runs the two against the same rows).
     */
    public function scopeSendable(Builder $query): Builder
    {
        return $query->where('is_used', 0)->where('using', 0)->whereNull('expire')->whereNull('vip_user_id');
    }

    public function isSendable(): bool
    {
        return (int) $this->is_used === 0 && (int) $this->using === 0 && $this->expire === null && $this->vip_user_id === null;
    }

    /**
     * Packs that still hold their item. `expire` NULL is a pack that was
     * bought but never used: its clock starts on first use
     * (PackService), so the buyer owns it,
     * permanently when `days` is 0. Leaving NULL out is what let an
     * item be sold to a second buyer (#220).
     */
    public function scopeStillHeld(Builder $query): Builder
    {
        // #722/#732: a pack that waits unopened in the bag holds its item until it is opened, deleted or its time is over - there is
        // no age at which it lets go by itself (the owner's decision: no ceiling on a duration).
        return $query->where(fn ($q) => $q->whereNull('packs.expire')
            ->orWhere('packs.expire', 0)
            ->orWhere('packs.expire', '>=', time()));
    }

    /**
     * A pack whose time is not over: expire NULL (unstarted), 0 (permanent) or still in the future. Exactly what
     * PackRepository::deleteExpirePack() leaves behind (it deletes expire != 0 and <= now), so a read that uses this
     * shows the same rows as a read after the clean-up ran (#648).
     */
    public function scopeNotEnded(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('packs.expire')
            ->orWhere('packs.expire', 0)
            ->orWhere('packs.expire', '>', time()));
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function senderable(): MorphTo
    {
        return $this->morphTo(null, 'sender_type', 'sender_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'dash_user_id');
    }

    public function userVip()
    {
        return $this->belongsTo(\App\Support\FeatureModels::of('user_vip'), 'vip_user_id');
    }

    public function scopeActive($query)
    {
        return $query->where(function ($q) {
            $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp);
        })->where('is_used', 1);
    }

    public function getTypeGet()
    {
        switch ($this->get_type) {
            case 1:
                return __('vip level automatic acquisition');
            case 2:
                return __('activities');
            case 3:
                return __('treasure box');
            case 4:
                return __('purchase');
            case 5:
                return __('background addition');
            case 6:
                return __('limited time purchase');
            default:
                return '-';
        }
    }

    public function getType()
    {
        switch ($this->type) {
            case 4:
                return trans('Avatar Frame');
            case 5:
                return trans('Bubble Frame');
            case 6:
                return trans('Entering Special Effects');
            case 10:
                return trans('Icon');
            case 11:
                return trans('intro animation');
            case 12:
                return trans('ware_type_12');
            case 13:
                return trans('hide country');
            case 18:
                return trans('colored name');
            case 19:
                return trans('profile visitors hide in');
            case 20:
                return trans('hide last active');
            case 22:
                return trans('upload GIF image');
            case 28:
                return trans('profile frame');
            default:
                return '-';
        }
    }



    public function getTypeNameAttribute()
    {
        $types = [
            1 => 'gem',
            2 => 'gifts',
            3 => 'coupons',
            4 => 'avatar frames',
            5 => 'bubble boxes',
            6 => 'entry effects',
            8 => 'badges',
            28 => 'profile frame',
        ];
        return __($types[$this->type] ?? '');
    }

    public function getGetTypeNameAttribute()
    {
        $getTypes = [
            1 => 'vip level automatic acquisition',
            2 => 'activities',
            3 => 'treasure box',
            4 => 'purchase',
            5 => 'background addition',
            6 => 'limited time purchase'
        ];
        return __($getTypes[$this->get_type] ?? '');
    }

    /**
     * What an admin screen should print in the "expires" cell. NULL expire is a
     * pack nobody has switched on yet: its clock starts on first use, so it is
     * "not started (N days)", not "forever" - printing the infinity sign for it
     * is what made every unused purchase look permanent (#420). Only a pack
     * with a real 0 (or no days at all) is "permanent".
     */
    public function durationLabel(): string
    {
        if ($this->expire === null) {
            $days = (int) $this->days;

            return $days > 0 ? __('mall::dashboard.packNotStarted', ['days' => $days]) : __('Forever');   // #732: no sign, and no hiding: an old row with no end says so
        }

        return (int) $this->expire > 0 ? date('Y-m-d H:i:s', (int) $this->expire) : __('Forever');
    }

    public function getFormattedExpireAttribute()
    {
        if (!is_null($this->expire)) {
            return date('Y-m-d H:i:s', $this->expire);
        }

        // if expire is NULL
        return (string) ($this->days ?? 0);;
    }

    public function getIsDressAttribute()
    {
        if (! in_array((int) $this->type, [4, 5, 6], true) || $this->user === null) {
            return 0;
        }

        // Worn means "the one pack the single reader says wins", never the users.dress_N cache (#607): a pack
        // worn by is_used with dress_N still NULL used to read as not worn. The reader runs once per user model
        // (the bag's packs share one eager-loaded user), so no query per pack.
        $user = $this->user;
        if (! $user->relationLoaded(\Modules\Mall\Services\Packs\ActivePrivilegeReader::RELATION)) {
            \Modules\Mall\Services\Packs\ActivePrivilegeReader::for([$user]);
        }
        $winner = $user->getRelation(\Modules\Mall\Services\Packs\ActivePrivilegeReader::RELATION)
            ->first(fn (Pack $p) => (int) $p->type === (int) $this->type);

        return $winner !== null && (int) $winner->id === (int) $this->id ? 1 : 0;
    }

    public function getTitleTextAttribute()
    {
        if (in_array($this->type, [4, 5, 6])) {
            return $this->expire
                ? date('Y-m-d H:i:s', $this->expire) . ' expire'
                : 'permanent';
        }

        if ($this->type == 2) {
            return "have {$this->num} value " . ($this->num * $this->price) . " diamond";
        }

        return "have {$this->num} individual {$this->title}";
    }

    public function getResolvedColorAttribute()
    {
        return $this->color ?? '';
    }

    public function getCreatedAtFormattedAttribute()
    {
        $tz = request()->header('tz')[0] ?? 'UTC';
        // Validate timezone
        if (!in_array($tz, timezone_identifiers_list())) {
            $tz = 'UTC'; // Fallback
        }
        return Carbon::parse($this->created_at)->setTimezone($tz)->format('Y-m-d H:i:s');
    }
}
