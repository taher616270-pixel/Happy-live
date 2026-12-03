<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The bottom bar's uploads (settings nav_icon_active_N / nav_icon_inactive_N, and the old single nav_icon_N both states fall back to) become
     * app_icons rows base.nav.slot_N.active / .inactive. Insert-if-missing: a row that is there is never overwritten, and the settings rows are
     * left where they are (a later one-off script removes them). The colours answer reads the table only from now on.
     */
    public function up(): void
    {
        if (! Schema::hasTable('app_icons') || ! Schema::hasTable('settings')) {
            return;
        }
        $now = now();
        for ($slot = 1; $slot <= 7; $slot++) {
            $legacy = $this->value("nav_icon_{$slot}");
            foreach (['active', 'inactive'] as $state) {
                $path = $this->value("nav_icon_{$state}_{$slot}") ?? $legacy;
                $key = "base.nav.slot_{$slot}.{$state}";
                if ($path === null || DB::table('app_icons')->where('key', $key)->exists()) {
                    continue;
                }
                $ext = strtolower(pathinfo(parse_url($path, PHP_URL_PATH) ?: $path, PATHINFO_EXTENSION));
                DB::table('app_icons')->insert([
                    'key' => $key,
                    'feature' => 'base',
                    'surface' => 'nav',
                    'path' => $path,
                    'mime' => ['png' => 'image/png', 'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'gif' => 'image/gif', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'][$ext] ?? 'application/octet-stream',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
    }

    private function value(string $key): ?string
    {
        $v = DB::table('settings')->where('key', $key)->value('value');

        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }
};
