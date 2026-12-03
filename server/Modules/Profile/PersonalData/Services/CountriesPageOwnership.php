<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who owns the records of the Countries page (its menu leaf and its five permissions) in feature_panel_rows: the profile, never admin_positions.
 *
 * The migration 2026_11_02_120000_take_over_the_countries_page moved them once. admin_positions' own migration
 * 2026_10_28_100000_record_the_countries_screen_rows_that_already_exist records those same rows as ITS own whenever it runs, which on a server
 * that installs admin_positions after the profile is after that move: the leaf would then have two owners and PanelMenuGate hides a row when ANY
 * of its owners is off. So the move is repeated at the end of every migrate run (CountryServiceProvider listens to MigrationsEnded). A record
 * only: no menu row, permission or grant is created, changed or removed. Idempotent, and cheap (a handful of indexed reads).
 */
final class CountriesPageOwnership
{
    private const FROM = 'admin_positions';

    private const TO = 'profile';

    private const PERMISSIONS = ['browse-country', 'create-country', 'edit-country', 'delete-country', 'status-switch-country'];

    public static function claim(): void
    {
        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }
        $rows = [['menu', 'countries']];
        foreach (self::PERMISSIONS as $slug) {
            $rows[] = ['permission', $slug];
        }
        foreach ($rows as [$kind, $key]) {
            $old = DB::table('feature_panel_rows')->where('feature_slug', self::FROM)->where('kind', $kind)->where('ref_key', $key);
            if (! (clone $old)->exists()) {
                continue;
            }
            if (DB::table('feature_panel_rows')->where('feature_slug', self::TO)->where('kind', $kind)->where('ref_key', $key)->exists()) {
                $old->delete();
            } else {
                $old->update(['feature_slug' => self::TO]);
            }
        }
    }
}
