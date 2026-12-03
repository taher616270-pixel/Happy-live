<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Services;

use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Modules\Profile\PersonalData\Entities\Country;

/**
 * Taking a country out of the list, as the panel does it (Countries page).
 *
 * The people who live in it are not a reason to refuse: they get no country (NULL) and choose again. Anything else that points at the row
 * (another feature's table with a country_id column or a foreign key to countries: agencies, positions, ...) is a reason to refuse, and the
 * answer names it; nothing is ever cascaded. A removed country's ISO code is remembered (setting `deleted_country_isos`) so the world seeder
 * does not bring it back.
 */
final class CountryRemoval
{
    public const DELETED_KEY = 'deleted_country_isos';

    /**
     * What else uses the country: "table.column" => number of rows. Empty = it can go. Found from the database itself (every column named
     * country_id and every foreign key to countries, but the users' own), so a feature that is installed later is counted without a change here.
     *
     * @return array<string, int>
     */
    public static function blockers(int $countryId): array
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        $pairs = [];
        foreach ($db->select('SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = ?', [$schema, 'country_id']) as $r) {
            $pairs[$r->t . '.' . $r->c] = [$r->t, $r->c];
        }
        foreach ($db->select('SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME = ?', [$schema, 'countries']) as $r) {
            $pairs[$r->t . '.' . $r->c] = [$r->t, $r->c];
        }

        $found = [];
        foreach ($pairs as $key => [$table, $column]) {
            if (in_array($table, ['users', 'countries'], true) || self::isView($table)) {
                continue;
            }
            $n = (int) $db->table($table)->where($column, $countryId)->count();
            if ($n > 0) {
                $found[$key] = $n;
            }
        }

        return $found;
    }

    /** Removes the country; its people get no country. Call only when blockers() is empty. */
    public static function remove(Country $country): void
    {
        DB::transaction(function () use ($country) {
            DB::table('users')->where('country_id', $country->id)->update(['country_id' => null]);
            self::remember((string) $country->iso);
            $country->delete();
        });
    }

    /** @return string[] upper-case ISO codes the owner removed */
    public static function deletedIsos(): array
    {
        $raw = (new SettingsService())->get(self::DELETED_KEY, '[]');
        $list = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);

        return array_values(array_unique(array_filter(array_map(fn ($v) => strtoupper(trim((string) $v)), (array) $list))));
    }

    /** a country added again by hand leaves the list of removed ones */
    public static function forget(string $iso): void
    {
        $iso = strtoupper(trim($iso));
        if ($iso !== '' && in_array($iso, self::deletedIsos(), true)) {
            self::store(array_values(array_diff(self::deletedIsos(), [$iso])));
        }
    }

    private static function remember(string $iso): void
    {
        $iso = strtoupper(trim($iso));
        if ($iso !== '' && ! in_array($iso, self::deletedIsos(), true)) {
            self::store([...self::deletedIsos(), $iso]);
        }
    }

    private static function store(array $isos): void
    {
        (new SettingsService())->set(self::DELETED_KEY, json_encode(array_values($isos)));
    }

    private static function isView(string $table): bool
    {
        return DB::connection()->selectOne('SELECT TABLE_TYPE t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [DB::connection()->getDatabaseName(), $table])?->t === 'VIEW';
    }
}
