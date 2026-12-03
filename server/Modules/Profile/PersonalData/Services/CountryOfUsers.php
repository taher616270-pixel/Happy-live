<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Services;

use Illuminate\Support\Facades\DB;

/**
 * countryOf('user', ids): the ISO code of the country each of these users lives in, from the profile's own countries list. What the regions ask about
 * the players of their area (by ISO, never by this list's ids). A user with no country, or in a country the list does not hold, is absent.
 */
final class CountryOfUsers
{
    /**
     * @param  list<int>  $userIds
     * @return array<int,string> user id => ISO (upper case)
     */
    public function iso(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn ($id) => $id > 0)));
        if ($userIds === []) {
            return [];
        }

        $out = [];
        foreach (array_chunk($userIds, 1000) as $chunk) {
            $rows = DB::table('users')
                ->join('countries', 'countries.id', '=', 'users.country_id')
                ->whereIn('users.id', $chunk)
                ->whereNotNull('countries.iso')
                ->get(['users.id as user_id', 'countries.iso as iso']);
            foreach ($rows as $row) {
                $out[(int) $row->user_id] = strtoupper((string) $row->iso);
            }
        }

        return $out;
    }
}
