<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use Encore\Admin\Auth\Database\Administrator;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class AdminUser extends Administrator
{
    // #8: this model extends the VENDOR
    // Administrator (a separate hierarchy from App\Models\Administrator), so
    // it needs its own SoftDeletes rather than inheriting it — same reasoning
    // as App\Models\Administrator's docblock (replaces the read-side-only
    // NotDeletedAdminScope, commit 5e90dc08).
    use SoftDeletes;

    protected $table = 'admin_users';
    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class, 'app_id');
    }

    /**
     * P5: the accounts of the given types, without naming the feature model that owns each type (the feature's account models all read this same table with a type filter of their own). An account with no type is nobody's: it is not an employee (the sign-in gate admits type 'employee' only).
     * No type given reaches no row, never every row.
     *
     *   AdminUser::ofType('sub-account type')->where('parent_id', $id)->pluck('id')
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     */
    public function scopeOfType($query, string ...$types)
    {
        $types = array_values(array_unique($types));

        if ($types === []) {
            return $query->whereRaw('1 = 0');
        }

        $qualified = $query->getModel()->getTable() . '.type';

        return $query->where(function ($q) use ($types, $qualified) {
            $q->whereIn($qualified, array_diff($types, ['employee']) ?: ['']);
            if (in_array('employee', $types, true)) {
                $q->orWhere($qualified, 'employee');
            }
        });
    }

    /**
     * The Encore base class pulls in DefaultDatetimeFormat, which formats dates as
     * 'Y-m-d H:i:s'. Every other model on `admin_users` uses the framework default
     * (ISO-8601 with the UTC marker) -- the last
     * per-model date formatting from ~266 models to get exactly that. This class
     * was the one left behind, so the same stored `created_at` came back
     * timezone-tagged or naked depending on which model had read the row.
     * Restored to the framework default rather than spreading the Encore format.
     */
    protected function serializeDate(DateTimeInterface $date)
    {
        return $date instanceof DateTimeImmutable
            ? CarbonImmutable::instance($date)->toJSON()
            : Carbon::instance($date)->toJSON();
    }
}
