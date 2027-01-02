<?php

namespace Modules\Family\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * The users of a family's members list. What a feature adds to a user (its picture, its VIP row, its membership rows) is that feature's
 * to name, asked by key; a relation a feature asked for but the model does not have (the feature is not installed, or lost its relation)
 * is left out of the read, so the list answers without that data instead of failing. Each relation is read once for the page's ids.
 */
final class FamilyUserReads
{
    public static function owner(int|string|null $id): ?User
    {
        return self::known(self::query()->with(['activeFamilyUser', 'UserVip'])->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar')))->find($id);
    }

    /** @param iterable<int|string> $ids */
    public static function admins(iterable $ids): Collection
    {
        $query = self::query()
            ->with(\App\Support\UserInfoSections::relationsFor('users_card', ['activeFamilyUser']))
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'));

        return self::known($query)->whereIn('id', $ids)->get();
    }

    /** @param iterable<int|string> $ids */
    public static function members(iterable $ids, int $perPage): LengthAwarePaginator
    {
        $query = \App\Support\UserExtensions::applyScope(
            self::query()->with('activeFamilyUser')->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar')),
            'withMembership'
        );

        return self::known($query)->whereIn('id', $ids)->orderBy((new User)->getQualifiedKeyName())->paginate($perPage);
    }

    private static function query(): Builder
    {
        return User::query();
    }

    /** keep only the relations the user model has: a dotted name or a ":columns" tail is judged by its first segment */
    private static function known(Builder $query): Builder
    {
        $model = $query->getModel();
        $query->setEagerLoads(array_filter(
            $query->getEagerLoads(),
            fn ($constraint, string $name) => $model->isRelation(explode('.', explode(':', $name, 2)[0], 2)[0]),
            ARRAY_FILTER_USE_BOTH
        ));

        return $query;
    }
}
