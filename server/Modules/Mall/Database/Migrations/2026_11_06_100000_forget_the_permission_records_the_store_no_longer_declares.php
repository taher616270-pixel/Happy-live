<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Until 2.1.28 the store's feature.json declared `edit-free-users` and `edit-users-family` (the free-users screen is the agencies' and the
 * users-family screen is the families'), and installing the store recorded both in feature_panel_rows as the store's own. 2.1.29 took them
 * out of the manifest and left the records, so `feature:upgrade` keeps reporting "recorded but no longer in feature.json".
 *
 * This forgets those two records of the store, and nothing else: the permissions themselves (admin_permissions), the roles that hold them
 * and the records of the feature that declares each one stay. Safe to run any number of times.
 */
return new class extends Migration {
    private const KEYS = ['edit-free-users', 'edit-users-family'];

    public function up(): void
    {
        DB::table('feature_panel_rows')
            ->where('feature_slug', 'mall')
            ->where('kind', 'permission')
            ->whereIn('ref_key', self::KEYS)
            ->delete();
    }

    public function down(): void
    {
        // nothing to restore: a record is not data, and the manifest no longer names these
    }
};
