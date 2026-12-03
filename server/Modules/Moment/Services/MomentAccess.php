<?php

namespace Modules\Moment\Services;

use App\Support\SearchFilters;
use Illuminate\Support\Facades\DB;

/**
 * Who may touch a moment: the one place the routes that act on someone else's moment (a gift, a share) ask. A moment that is gone, a block between the
 * person and its author (either way), and the author acting on his own moment are each a refusal with its own name.
 */
final class MomentAccess
{
    public const GONE = 'gone';

    public const BLOCKED = 'blocked';

    public const OWN = 'own';

    /** @return ?string null when the person may act on the moment, else GONE, OWN or BLOCKED */
    public static function refusal(int $personId, int $momentId, bool $allowOwn = false): ?string
    {
        $author = DB::table('moment')->where('id', $momentId)->value('user_id');
        if ($author === null) {
            return self::GONE;
        }
        if ((int) $author === $personId) {
            return $allowOwn ? null : self::OWN;
        }

        return in_array((int) $author, SearchFilters::excludedUserIds($personId), true) ? self::BLOCKED : null;
    }
}
