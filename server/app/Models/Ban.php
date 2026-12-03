<?php

namespace App\Models;

use App\Enums\BanDuration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Ban extends Model
{

    protected $guarded = [];

    protected $casts = [
        'expires_at' => 'datetime',
        'lifted_at'  => 'datetime',
    ];

    protected static function booted(): void
    {
        // expires_at is derived from duration unless the writer set it, so a
        // row can never be permanent by omission.
        static::creating(function (Ban $ban) {
            if ($ban->expires_at !== null || (int) $ban->duration >= BanDuration::PERMANENT_FROM_HOURS) {
                return;
            }
            $ban->expires_at = now()->addHours((int) $ban->duration);
        });
    }

    public function user()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }

    /**
     * The reason the operator wrote: ONE text, in whatever language he wrote it. It is stored in the column of the panel's default language
     * (DefaultLanguageText::column); a row written before that carries the same text in both, a row of another writer may have only one.
     */
    public function getReasonAttribute(): string
    {
        $own = \App\Support\I18n\DefaultLanguageText::column('bans', 'description');
        $other = $own === 'description_ar' ? 'description_en' : 'description_ar';

        return trim((string) ($this->getAttributes()[$own] ?? '')) !== '' ? (string) $this->getAttributes()[$own] : (string) ($this->getAttributes()[$other] ?? '');
    }


    public function staff()
    {
        return $this->belongsTo(Admin::class, 'staff_id');
    }

    public function liftedByAdmin()
    {
        return $this->belongsTo(Admin::class, 'lifted_by');
    }

    /**
     * The bans of one account, found by its small id (bans.user_id). A row written before that column was filled has no user_id and
     * is found by the uid it was written with, so nothing is lost while the one-off script fills the old rows. Device and network
     * rows that name no user are not touched here: they are read by their device / address.
     */
    public function scopeOfAccount(Builder $query, ?int $userId, ?string $uid = null): Builder
    {
        if ($userId === null && ($uid === null || $uid === '')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $w) use ($userId, $uid) {
            if ($userId !== null) {
                $w->where($w->getModel()->qualifyColumn('user_id'), $userId);
            }
            if ($uid !== null && $uid !== '') {
                $w->orWhere(fn (Builder $old) => $old->whereNull($old->getModel()->qualifyColumn('user_id'))->where($old->getModel()->qualifyColumn('uid'), $uid));
            }
        });
    }

    /**
     * Not lifted and not expired. A NULL expires_at is permanent only with a
     * permanent duration; otherwise the row predates the backfill and ends at
     * created_at + duration, as every reader has always read it.
     */
    public function scopeActive(Builder $query): Builder
    {
        $now = now();
        $column = fn (string $name) => $query->getModel()->qualifyColumn($name);

        return $query->whereNull($column('lifted_at'))
            ->where(fn (Builder $q) => $q->where($column('expires_at'), '>', $now)
                ->orWhere(fn (Builder $q) => $q->whereNull($column('expires_at'))
                    ->where(fn (Builder $q) => $q->where($column('duration'), '>=', BanDuration::PERMANENT_FROM_HOURS)
                        ->orWhereRaw('DATE_ADD(' . $column('created_at') . ', INTERVAL ' . $column('duration') . ' HOUR) > ?', [$now]))));
    }

    /** When this ban ends; null = permanent. */
    public function endsAt(): ?\Carbon\CarbonInterface
    {
        if ($this->expires_at !== null) {
            return $this->expires_at;
        }
        if ((int) $this->duration >= BanDuration::PERMANENT_FROM_HOURS || $this->created_at === null) {
            return null;
        }

        return $this->created_at->copy()->addHours((int) $this->duration);
    }


    public static function liftAllOfRestriction(User|string $who, string $restriction, ?int $liftedBy): int
    {
        return static::lift(
            static::ofAccountOf($who)->where('type', 'restriction')->where('restriction', $restriction),
            $liftedBy
        );
    }

    /** The bans query of a user, or of the account a bare uid belongs to (its id looked up). */
    public static function ofAccountOf(User|string $who): Builder
    {
        if ($who instanceof User) {
            return static::query()->ofAccount($who->getKey() === null ? null : (int) $who->getKey(), (string) $who->uid);
        }

        $id = User::query()->where(\App\Support\Identity\UserNumber::column(), $who)->value('id');

        return static::query()->ofAccount($id === null ? null : (int) $id, $who);
    }

    public static function lift(Builder $query, ?int $liftedBy, ?string $reason = null): int
    {
        $now = now();

        return $query->active()->update([
            'lifted_at'  => $now,
            'lifted_by'  => $liftedBy,
            'lifted_reason' => $reason,
            'expires_at' => $now,
            'duration'   => static::hoursServedExpression($now),
            'updated_at' => $now,
        ]);
    }

    /**
     * Whole hours between created_at and $now, measured against the app clock
     * (created_at is written in the app timezone; the database NOW() may not be).
     */
    public static function hoursServedExpression(\DateTimeInterface $now): \Illuminate\Contracts\Database\Query\Expression
    {
        // a connection the idle-connection listener closed has no PDO until something reopens it
        $connection = DB::connection();
        $connection->reconnectIfMissingConnection();
        $at = $connection->getPdo()->quote($now->format('Y-m-d H:i:s'));

        return DB::raw("GREATEST(TIMESTAMPDIFF(HOUR, created_at, {$at}), 0)");
    }
}
