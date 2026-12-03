<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Countries page (admin/countries) is the profile's now: it was a page of admin_positions. On a server that has it, its menu leaf and its five
 * permissions (browse / create / edit / delete / status-switch) were recorded as admin_positions' own in feature_panel_rows; they become the
 * profile's, so switching the profile off hides the leaf and switching admin_positions off no longer does. A record only: no menu row, permission
 * or role grant is created, changed or removed. Idempotent.
 */
return new class extends Migration
{
    private const FROM = 'admin_positions';

    private const TO = 'profile';

    private const PERMISSIONS = ['browse-country', 'create-country', 'edit-country', 'delete-country', 'status-switch-country'];

    public function up(): void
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
            if (DB::table('feature_panel_rows')->where('feature_slug', self::TO)->where('kind', $kind)->where('ref_key', $key)->exists()) {
                $old->delete();
            } else {
                $old->update(['feature_slug' => self::TO]);
            }
        }
    }

    public function down(): void
    {
        // nothing to undo: a record is not data
    }
};
