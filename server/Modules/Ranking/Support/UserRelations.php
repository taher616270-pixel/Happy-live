<?php

declare(strict_types=1);

namespace Modules\Ranking\Support;

use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * The decorations of a board row (the vip, the country, the medals) belong to other features. A relation the users model does
 * not have, or whose table this install does not have, is not loaded and reads as nothing: the board never fails because a feature is absent.
 */
final class UserRelations
{
    /** @var array<string,bool> relation => it can be read on this install (per process) */
    private static array $can = [];

    public static function available(string $relation): bool
    {
        if (! isset(self::$can[$relation])) {
            $user = new User();
            self::$can[$relation] = $user->isRelation($relation)
                && Schema::hasTable($user->{$relation}()->getRelated()->getTable());
        }

        return self::$can[$relation];
    }

    /** the relation's value (loaded, or read now for a user that was not hydrated by the board), null when the feature is absent */
    public static function get(User $user, string $relation): mixed
    {
        if ($user->relationLoaded($relation)) {
            return $user->getRelation($relation);
        }

        return self::available($relation) ? $user->{$relation} : null;
    }

    /**
     * @param array<int|string, mixed> $relations eager-load specs ('UserVip:id,level', 'UserVip.OVip:id', 'medals' => fn)
     * @return array<int|string, mixed> the ones this install can load
     */
    public static function loadable(array $relations): array
    {
        $out = [];
        foreach ($relations as $key => $spec) {
            $name = is_string($key) ? $key : (string) $spec;
            if (self::available(explode('.', explode(':', $name)[0])[0])) {
                $out[$key] = $spec;
            }
        }

        return $out;
    }
}
