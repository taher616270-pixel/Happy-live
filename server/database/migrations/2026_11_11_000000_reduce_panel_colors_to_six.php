<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The panel owns six colours (primary, secondary, background, card, text, header), stored as palette_<role>; every other
     * colour of the app is computed from them. The 57-roles-by-two-looks rows (palette_light_<role>, palette_dark_<role>) are
     * removed, with nothing kept under the old names. A colour the admin had set in the light look for one of the six is carried
     * over; the others start from the shipped values in database/data/panel-colors.json. The migration reads that file and writes
     * with the query builder: it depends on no application class. It moves colors_updated_at forward so the apps refetch. There is no way back (down() is empty): the 51 other roles and the dark look's own values are gone for good.
     */
    private const COLORS = ['primary', 'secondary', 'background', 'card', 'text', 'header'];

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $defaults = json_decode((string) file_get_contents(database_path('data/panel-colors.json')), true, 512, JSON_THROW_ON_ERROR)['inputs'];

        DB::transaction(function () use ($defaults): void {
            $old = DB::table('settings')->where('key', 'like', 'palette\_light\_%')->pluck('value', 'key');
            $now = now();
            foreach (self::COLORS as $color) {
                $value = $this->hex($old['palette_light_' . $color] ?? null);
                $current = DB::table('settings')->where('key', 'palette_' . $color)->first();
                if ($current !== null && $this->hex($current->value) !== null) {
                    continue;
                }
                $value ??= strtoupper((string) $defaults[$color]['default']);
                if ($current === null) {
                    DB::table('settings')->insert(['key' => 'palette_' . $color, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
                } else {
                    DB::table('settings')->where('key', 'palette_' . $color)->update(['value' => $value, 'updated_at' => $now]);
                }
            }
            DB::table('settings')->where(function ($q): void {
                $q->where('key', 'like', 'palette\_light\_%')->orWhere('key', 'like', 'palette\_dark\_%');
            })->delete();

            // the computed colours differ from the old rows: a phone that already fetched the colours fetches them again
            $previous = (int) (DB::table('settings')->where('key', 'colors_updated_at')->value('value') ?? 0);
            $next = max(time(), $previous + 1);
            foreach (['colors_updated_at', 'color_setting_updated_at'] as $key) {
                if (DB::table('settings')->where('key', $key)->exists()) {
                    DB::table('settings')->where('key', $key)->update(['value' => (string) $next, 'updated_at' => $now]);
                } else {
                    DB::table('settings')->insert(['key' => $key, 'value' => (string) $next, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        });
        Cache::forget('all_settings');
    }

    public function down(): void
    {
    }

    private function hex(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        if (preg_match('/^#?([0-9A-Fa-f]{6})$/D', $value, $m) === 1) {
            return '#' . strtoupper($m[1]);
        }
        if (preg_match('/^#?([0-9A-Fa-f])([0-9A-Fa-f])([0-9A-Fa-f])$/D', $value, $m) === 1) {
            return strtoupper('#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
        }

        return null;
    }
};
