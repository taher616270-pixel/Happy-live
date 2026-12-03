<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The base used to plant the Support section and its Complaints page; the tickets are the customer_service add-on's now. An install
     * made before that still holds those two menu rows with no owner (a 404 in the sidebar). They go, with their links in admin_role_menu:
     * an EXPLICIT list, never a general prune - a row an administrator made by hand is not on it.
     *
     * Left alone, always: the complaints PERMISSIONS and their grants (the add-on adopts them when it is installed, so the roles that hold
     * them keep them); every row when the add-on is on (modules_statuses.json, app_features) or a feature recorded the row in
     * feature_panel_rows. Safe to run twice.
     */
    private const COMPLAINTS_URI = 'tickets';

    private const SECTION_TITLE = 'Support';

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu') || $this->customerServiceIsOn()) {
            return;
        }

        if (! $this->recorded('menu', self::COMPLAINTS_URI)) {
            $this->deleteMenu(DB::table('admin_menu')->where('uri', self::COMPLAINTS_URI)->pluck('id')->all());
        }

        if (! $this->recorded('menu', 'section:' . self::SECTION_TITLE)) {
            $sections = DB::table('admin_menu')->where('parent_id', 0)->where('title', self::SECTION_TITLE)
                ->where(fn ($q) => $q->whereNull('uri')->orWhere('uri', ''))->pluck('id')->all();
            foreach ($sections as $id) {
                if (! DB::table('admin_menu')->where('parent_id', $id)->exists()) {
                    $this->deleteMenu([$id]);
                }
            }
        }
    }

    private function customerServiceIsOn(): bool
    {
        $file = (string) (config('modules.activators.file.statuses-file') ?: base_path('modules_statuses.json'));
        // the switch file is read here on its own: JSON of module => on/off (a missing file means every module off; a broken one stops the migration, as the app does)
        if (is_file($file)) {
            $raw = file_get_contents($file);
            $map = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
            if (! is_array($map) || ($map === [] && trim((string) $raw) !== '{}')) {
                throw new RuntimeException("{$file} is empty or not valid JSON: refusing to guess which modules are on.");
            }
            if ($map['CustomerService'] ?? false) {
                return true;
            }
        }

        return Schema::hasTable('app_features')
            && DB::table('app_features')->where('slug', 'customer_service')->where('status', '<>', 0)->exists();
    }

    private function recorded(string $kind, string $key): bool
    {
        return Schema::hasTable('feature_panel_rows')
            && DB::table('feature_panel_rows')->where('kind', $kind)->where('ref_key', $key)->exists();
    }

    /** @param list<int|string> $ids */
    private function deleteMenu(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        if (Schema::hasTable('admin_role_menu')) {
            DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
        }
        DB::table('admin_menu')->whereIn('id', $ids)->delete();
    }

    /** No way back: the rows return by themselves when the add-on is installed (it plants its own menu). */
    public function down(): void
    {
    }
};
