<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * The app's colours are the six palette_<role> rows; the colour-set pick, the brand colours, the three background regions
     * (colour, ramp or picture) and the old background pictures no longer have a screen, a save or an answer, and no code reads them.
     * Their rows go, and the pictures the region rows and the picture rows pointed at go with them (only a file this server's own
     * uploader named: images/<32 hex>.<ext>, and only if no other row still holds the same path). It reads no application class.
     */
    private const KEYS = [
        'app_palette', 'brand_primary', 'brand_card', 'brand_ink', 'brand_border', 'brand_background', 'brand_header_bg', 'brand_nav_bg',
        'brand_colors', 'brand_regions', 'brand_background_type', 'brand_background_image', 'brand_image', 'app_background_image',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $match = function ($q): void {
            $q->whereIn('key', self::KEYS)->orWhere('key', 'like', 'brand\_region\_%');
        };

        $paths = [];
        foreach (DB::table('settings')->where($match)->pluck('value') as $value) {
            foreach ($this->paths((string) $value) as $path) {
                $paths[$path] = true;
            }
        }

        DB::table('settings')->where($match)->delete();

        $default = (string) config('filesystems.default', 'local');
        $disk = config('filesystems.disks.' . $default . '.url') ? $default : 'public';

        foreach (array_keys($paths) as $path) {
            if ($this->heldElsewhere($path)) {
                continue;
            }
            if (DB::table('settings')->where('value', 'like', '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $path) . '%')->exists()) {
                continue;
            }
            try {
                Storage::disk($disk)->delete($path);
            } catch (\Throwable) {
                // a picture that cannot be deleted stays on disk; the rows are already gone
            }
        }
    }

    public function down(): void
    {
    }

    /**
     * A path typed by hand into another row is not ours to delete: the settings rows and the admins' pictures are checked. Other
     * tables are not scanned (an uploaded name is unique to its upload, so only a hand-typed path can be shared).
     */
    private function heldElsewhere(string $path): bool
    {
        return Schema::hasTable('admin_users') && Schema::hasColumn('admin_users', 'avatar')
            && DB::table('admin_users')->where('avatar', $path)->exists();
    }

    /** @return list<string> */
    private function paths(string $value): array
    {
        $found = [];
        $decoded = json_decode($value, true);
        $candidates = is_array($decoded) ? [$decoded['image'] ?? null] : [$value];
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && preg_match('#^(?:images[/\\\\])([0-9a-f]{32}\.(?:jpg|png|gif|webp))$#D', $candidate, $m) === 1) {
                $found[] = 'images/' . $m[1];
            }
        }

        return $found;
    }
};
