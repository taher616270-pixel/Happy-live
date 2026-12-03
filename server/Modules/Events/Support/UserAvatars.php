<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use App\Models\User;
use App\Support\Avatar;
use Illuminate\Support\Collection;

/**
 * The pictures of the users an event page lists, asked from whichever feature keeps pictures (App\Support\Avatar), keyed by user id and
 * shaped like the rows the pages read (`->avatar`). A server without a picture feature gets rows with no avatar, never an error.
 */
final class UserAvatars
{
    /**
     * The name and the picture of the users a page lists, ONE read of the users for every board on the page, keyed by user id.
     *
     * @param  iterable<int|null>  $ids
     * @return Collection<int, object{name: string, avatar: ?string}>
     */
    public static function profiles(iterable $ids): Collection
    {
        $ids = collect($ids)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return \App\Support\UserPayload::preload(User::query(), 'avatar')->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (User $user) => [$user->id => (object) ['name' => (string) ($user->name ?? ''), 'avatar' => Avatar::of($user)]]);
    }

    /**
     * @param  iterable<int|null>  $ids
     * @return Collection<int, object{avatar: ?string}>
     */
    public static function byId(iterable $ids): Collection
    {
        $ids = collect($ids)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return \App\Support\UserPayload::preload(User::query(), 'avatar')->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (User $user) => [$user->id => (object) ['avatar' => Avatar::of($user)]]);
    }
}
