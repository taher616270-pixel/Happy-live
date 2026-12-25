<?php

namespace Modules\VoiceRooms\Entities;

use DB;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\VoiceRooms\Entities\RoomLevelTier;
use Modules\Chat\Entities\ChatMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Modules\Family\Entities\Family;
use App\Models\User;
use Modules\RoomTarget\Entities\RoomTargetEarning;

/**
 * @method static withoutProfileAppends()
 */
class Room extends Model
{
    public const PK_IMAGE = 'custom_image/pk.png';
    public const BACKGROUND_IMAGE_MODE_8 = 'arab.jpeg';
    public const CINEMA_IMAGE = 'custom_image/back-black.png';

    /** @var array<string, ?string> */
    private array $presetBackgroundMemo = [];

    /*
 * To enable and disable observer saving and updating methods
 */
    public $enableSaving = true;

    public static $withoutAppends = false;

    protected $guarded = [];

    protected $appends = ['lang', 'country'];

    protected $casts = [
        'is_pk' => 'boolean',
        'is_comment_closed' => 'boolean',
        'chat_tabs_enabled' => 'boolean',
        'is_live' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'uid');
    }

    public function roomLevel()
    {
        return $this->belongsTo(RoomLevelTier::class, 'level_id');
    }

    public function roomSalary()
    {
        return $this->hasMany(RoomTargetEarning::class, 'room_id');
    }

    public function getSalaryAttribute()
    {
        // no room-target add-on installed: the room has no earnings
        if (! \Modules\VoiceRooms\Domain\Repositories\RoomEarningsRepository::present()) {
            return 0;
        }

        $salary = RoomTargetEarning::query()->where('room_id', $this->id)->where('is_paid', 0)->sum(DB::raw('earning_usd - cut_amount'));

        return $salary;
    }

    public function EnterRoom()
    {
        return $this->hasOne(EnteredRoom::class, 'rid');
    }

    public function scopeWithoutProfileAppends(Builder $query): Builder
    {
        self::$withoutAppends = true;

        return $query;
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'uid', 'id');
    }


    public function microphones(): HasMany
    {
        return $this->hasMany(RoomMicrophone::class);
    }

    // public function getLangAttribute()
    // {
    //     if (self::$withoutAppends) {
    //         return;
    //     }

    //     return @$this->owner->country->language;
    // }

    public function getLangAttribute()
    {
        if (self::$withoutAppends) {
            return null;
        }

        // prevent lazy loading
        if (! $this->relationLoaded('owner')) {
            return null;
        }

        if (! $this->owner || ! $this->owner->relationLoaded('country')) {
            return null;
        }

        return $this->owner->country->language ?? null;
    }

    // public function getCountryAttribute()
    // {
    //     if (self::$withoutAppends) {
    //         return;
    //     }
    //     $country = @$this->owner->country;

    //     return $country;
    // }

    public function getCountryAttribute()
    {
        if (self::$withoutAppends) {
            return null;
        }

        // prevent lazy-loading queries
        if (! $this->relationLoaded('owner')) {
            return null;
        }

        $owner = $this->owner;

        if (! $owner || ! $owner->relationLoaded('country')) {
            return null;
        }

        return $owner->country;
    }


    public function myClass()
    {
        return $this->belongsTo(RoomCategory::class, 'room_class')->select('name', 'img');
    }

    public function myType()
    {
        return $this->belongsTo(RoomCategory::class, 'room_type')->select('name', 'img');
    }


    public function roomCategory()
    {
        return $this->belongsTo(RoomCategory::class, 'room_type');
    }

    // pks, lastPk, taskStream, taskStreamRoom and lastPkSession are the PK add-ons': they register them on Room from its provider
    // (Room::resolveRelationUsing). A query that eager-loads them goes through App\Support\KnownRelations; reading one of them
    // on a server without the add-on gives null, like any attribute the model does not have.

    /**
     * The room's running diamond total as the app renders it: the figure beside
     * the cup in the room header, on every room card, and inside each gift
     * frame. One accessor so those can never disagree.
     *
     * Backed by Room Rank (RoomRank::value): what was sent in the room this
     * month, lucky gifts included, the same figure as the monthly tab of the
     * room's rank sheet. NOT rooms.session:
     * that counter was never backfilled, so every room that earned its
     * diamonds before it existed reads 0, and NOT rooms.total_diamond, which
     * is written for audio rooms only and credits lucky gifts their full cost
     * (measured 9-10x higher on the same rooms).
     */
    public function getSessionStringAttribute()
    {
        return numToString(\Modules\VoiceRooms\Gifts\Support\RoomRank::value((int) $this->id));
    }

    public function getMicrophoneAttribute()
    {
        // Use already-loaded relation
        $microphones = $this->relationLoaded('microphones')
            ? $this->microphones
            : collect(); // or $this->microphones()->get() if you REALLY need fallback

        return $microphones
            ->sortBy('position')
            ->map(function ($mic) {
                $userId = $mic->user_id ?? 0;
                $status = $mic->status ?? 0;

                return $userId > 0
                    ? "{$userId}#{$status}"
                    : (string) $status;
            })
            ->implode(',');
    }

    public function getMicrophoneOnlyUsersAttribute()
    {
        return  $this->attributes['microphone'] ?? '';
    }
    public function getAllMicrophoneAttribute()
    {
        return  $this->attributes['microphone'] ?? '';
    }

    public function getMainMicrophoneAttribute()
    {
        $microphoneWithOldSeat = array_key_exists('microphone', $this->attributes) ? $this->attributes['microphone'] : '';
        $microphoneWithOldSeat = explode(',', $microphoneWithOldSeat);
        $array = array_map(function ($id) {
            $arr = collect(explode('#', $id));
            $value = $arr->last();

            return $value > 0 ? 0 : $value;
        }, $microphoneWithOldSeat);

        return implode(',', $array);
    }

    public function getCountRoomSocketAttribute()
    {
        $ids = explode(',', $this->room_visitor);
        /*$countPacks = Pack::query()->whereIn('user_id', $ids)
            ->where('is_used', 1)
            ->where('type', 17)
            ->where(function ($q) {
                $q->where('packs.expire', 0)->orWhere('packs.expire', '>=', time());
            })
            ->count();

        foreach ($ids as $indes => $id) {
            if ($id === '' || $id < 0) {
                unset($ids[$indes]);
            }
        }*/

        return count($ids);
    }

    public function getCountRoomSocketV2Attribute()
    {
        // Optimize: Use DB count if relation not loaded to avoid N+1 query
        if (!$this->relationLoaded('roomVisitors')) {
            return RoomVisitor::where('room_id', $this->id)->count();
        }

        return $this->roomVisitors->count();
    }

    public function roomVisitors(): HasMany
    {
        return $this->hasMany(RoomVisitor::class, 'room_id');
    }

    public function roomVisitorUsers(): HasManyThrough
    {
        return $this->hasManyThrough(
            User::class,        // Final model
            RoomVisitor::class, // Intermediate model
            'room_id',          // Foreign key on room_visitors table
            'id',               // Foreign key on users table
            'id',               // Local key on rooms table
            'user_id'           // Local key on room_visitors table
        );
    }

    public function getRoomVisitorAttribute(): string
    {
        $usersIds = $this->roomVisitors->pluck('user_id')->toArray();

        return count($usersIds) > 0 ? implode(',', $usersIds) : '';
    }

    public function getRoomVisitorNewAttribute(): string
    {
        return $this->visitor_ids ?? '';
    }

    public function topUser()
    {
        return $this->belongsTo(User::class, 'top_user_id');
    }

    // backgroundImage (the running owner background) is a relation of the room-backgrounds add-on; without it the room reads null



    public function getVisitorsImages()
    {
        // Optimize: Check if relation is loaded to avoid N+1 query
        if (!$this->relationLoaded('roomVisitorUsers')) {
            // Load the relation with profile if not already loaded
            $this->load('roomVisitorUsers.profile');
        }

        return $this->roomVisitorUsers->pluck('profile.avatar');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'chat_room_id', 'id');
    }


    /** the room's chosen background, else the enabled one numbered like the room: asked of whoever keeps the backgrounds catalogue (none: null); once per room instance */
    private function presetBackgroundImage(): ?string
    {
        $key = (int) $this->room_background . ':' . (int) $this->id;
        if (! array_key_exists($key, $this->presetBackgroundMemo)) {
            $own = $this->room_background ? \App\Support\FeatureCalls::call('store.background_image', null, (int) $this->room_background) : null;
            $this->presetBackgroundMemo[$key] = $own ?? \App\Support\FeatureCalls::call('store.enabled_background_image', null, (int) $this->id);
        }

        return $this->presetBackgroundMemo[$key];
    }

    public function getFinalRoomImageAttribute()
    {
        if ($this->is_pk_custom && $this->mode === 3) {
            return self::PK_IMAGE;
        }
        if ($this->mode === 8) {
            return self::BACKGROUND_IMAGE_MODE_8;
        }
        return $this->backgroundImage?->img
            ?? $this->presetBackgroundImage()
            ?? request()->default_background;
    }

    public function getModeAttribute($value)
    {
        return $value === 0 ? 3 : $value;
    }

    public function scopeWithoutVisitorsAndActiveMic($query)
    {
        return $query->whereDoesntHave('roomVisitors')
            ->where('microphone', '!=', '0,0,0,0,0,0,0,0,0,0');
    }

    public function bans()
    {
        return $this->hasMany(BanRoom::class);
    }

    protected function getAdminsAttribute()
    {
        return explode(',', $this->room_admin);
    }

    public function admins()
    {
        return $this->hasMany(User::class, 'id', 'room_admin');
    }

    /**
     * Get administrators from the new normalized table
     */
    public function administrators()
    {
        return $this->hasMany(\Modules\VoiceRooms\Entities\RoomAdministrator::class, 'room_id');
    }

    /**
     * Get blacklisted users from the new normalized table
     */
    public function blacklistedUsers()
    {
        return $this->hasMany(\Modules\VoiceRooms\Entities\RoomBlacklist::class, 'room_id')
            ->valid();
    }


    public function scopeAudio(Builder $query)
    {
        return $query->where('rooms.type', 'audio');
    }

    public function admins_v2()
    {
        return User::whereIn('id', explode(',', $this->room_admin ?? ''))
            ->get();
    }

    public function getTotalAdminsAttribute(): int
    {
        return (int) $this->max_admin + (int) $this->additional_admin;
    }
}
