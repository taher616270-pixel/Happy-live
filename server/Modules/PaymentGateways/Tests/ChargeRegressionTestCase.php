<?php

namespace Modules\PaymentGateways\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The regression base with the agency fixtures: an agency row, the shared tenant country, and the agency/wallet tables a test of agencies needs.
 */
abstract class ChargeRegressionTestCase extends RegressionTestCase
{
    /** @return list<string> the tables a test needs; a test of the base alone names only the base's */
    protected function requiredTables(): array
    {
        return ['users', 'agencies', 'users_wallets', 'wallet_logs'];
    }

    /**
     * The shared QA country row, created on first use inside the test's own
     * transaction and reused for the rest of it.
     *
     * A literal `country_id => 1` is a lie: `countries.id` is an AUTO_INCREMENT
     * and the migrated QA schema starts with ZERO country rows, so id 1 only
     * ever exists by accident (and DatabaseTransactions rolls the row back
     * without rewinding the counter, so it stops existing after the first
     * test). agencies.country_id is a real FK -> countries.id, so the literal
     * is an FK error on a clean schema and a silently WRONG tenant on a seeded
     * one.
     *
     * One shared row per test, not one per fixture: several guards put the same
     * value on `admin_users.country_id` and on the agency, and the country
     * scope only matches when both sides carry the same id.
     */
    protected function sharedCountryId(): int
    {
        $byIso = Schema::hasColumn('countries', 'iso');

        $existing = $byIso
            ? DB::table('countries')->where('iso', 'QQ')->value('id')
            : DB::table('countries')->where('name', 'QA-SHARED')->value('id');

        if ($existing) {
            return (int) $existing;
        }

        $row = [
            'name'       => 'QA-SHARED',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        // iso / iso3 are UNIQUE since 2026_08_19_170000, so the values must be
        // stable (one row reused) rather than random (a new row per call).
        $optional = [
            'e_name'           => 'QA-SHARED',
            'flag'             => '',
            'status'           => '1',
            'phone_code'       => '000',
            'language'         => 'en',
            'iso'              => 'QQ',
            'iso3'             => 'QQQ',
            'continent_name'   => 'QA',
            'e_continent_name' => 'QA',
            'coins'            => 0,
        ];

        foreach ($optional as $col => $val) {
            if (Schema::hasColumn('countries', $col)) {
                $row[$col] = $val;
            }
        }

        return (int) DB::table('countries')->insertGetId($row);
    }

    /**
     * Insert an agency row directly (the Eloquent models carry heavy global
     * scopes / observers we don't want in a fixture) and return its id.
     */
    protected function insertAgency(array $overrides = []): int
    {
        $row = array_merge([
            'name'          => 'QA-AG-' . uniqid(),
            // NULL, never 0: agencies carry UNIQUE(app_owner_id, type), and
            // MySQL allows repeated NULLs there but not repeated zeros — two
            // ownerless fixtures of the same type would collide on 1062.
            'app_owner_id'  => null,
            'type'          => 1,
            'is_frozen'     => 0,
            'created_at'    => now(),
            'updated_at'    => now(),
        ], $overrides);

        // No country_id default on purpose: agencies.country_id is nullable, and
        // a fixture that omits it means "no tenant". Filling one in silently put
        // three portal guards out of the acting admin's scope (measured: the
        // country portal answered 404 "Agency not found" for
        // AgencyOwnerVacancyPortalTest / AgencyOwnerMembershipPersistsTest).
        // Callers that need a tenant pass ['country_id' => $this->sharedCountryId()].
        return DB::table('agencies')->insertGetId($row);
    }
}
