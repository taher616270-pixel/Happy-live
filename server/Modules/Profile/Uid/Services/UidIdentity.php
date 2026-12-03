<?php

declare(strict_types=1);

namespace Modules\Profile\Uid\Services;

use App\Support\IdSearch;
use App\Support\Identity\IdentityMethod;
use App\Support\Identity\SearchableIdentity;
use Illuminate\Support\Facades\DB;

/**
 * A person known by the UID of the account (identity.methods): it is what is SHOWN for the person (it outranks the plain ID), an exact UID
 * finds him, and a fragment of a UID is what a search box takes. A special number a feature lets him wear outranks it in turn.
 */
final class UidIdentity implements IdentityMethod, SearchableIdentity
{
    /** a UID is digits (the typed value is normalised the way a stored one is: Arabic digits, trimmed) */
    private const SHAPE = '/\A[0-9]{1,20}\z/D';

    /** a fragment shorter than this matches half the table: it is not searched */
    private const MIN_SEARCH = IdSearch::MIN_LIKE_LENGTH;

    public function key(): string
    {
        return 'uid';
    }

    public function priority(): int
    {
        return 10;
    }

    public function accepts(string $input): bool
    {
        return (bool) preg_match(self::SHAPE, IdSearch::normalize($input));
    }

    public function displayFor(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $out = [];
        foreach (DB::table('users')->whereIn('id', $userIds)->whereNotNull('uid')->get(['id', 'uid']) as $row) {
            if ((string) $row->uid !== '') {
                $out[(int) $row->id] = (string) $row->uid;
            }
        }

        return $out;
    }

    public function resolve(string $value): array
    {
        $uid = IdSearch::normalize($value);
        if ($uid === '') {
            return [];
        }

        return DB::table('users')->where('uid', $uid)->limit(50)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function search(string $typed): array
    {
        $uid = IdSearch::normalize($typed);
        if (mb_strlen($uid) < self::MIN_SEARCH) {
            return [];
        }

        return DB::table('users')->where('uid', 'like', IdSearch::contains($uid))->limit(500)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
