<?php

declare(strict_types=1);

namespace Modules\Themes\Services;

use App\Services\SettingsService;
use App\Support\FeatureSwitch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Themes\Entities\Theme;
use Modules\Themes\Entities\ThemeImage;

/**
 * The themes of this server and the one that is on. A theme is a name and a look per point; the app is told the active theme as
 * `{id, name, looks:{point: look}}`, restricted to what the features declare right now (a look that was removed, or whose feature is off,
 * is simply not sent: the app draws that page's default). Saved rows are never rewritten by what a feature declares later.
 */
final class ThemeBook
{
    public const ACTIVE_KEY = 'active_theme_id';
    public const VERSION_KEY = 'themes_updated_at';

    /** @return array{id:int,name:string,looks:array<string,string>,version:string}|null null: no active theme, or the stored id points at nothing */
    public static function payload(): ?array
    {
        $id = (int) (SettingsService::getSettingValue(self::ACTIVE_KEY) ?? 0);
        if ($id <= 0) {
            return null;
        }
        $row = Cache::rememberForever(self::cacheKey($id), function () use ($id): ?array {
            $theme = Theme::query()->with('looks')->find($id);

            return $theme === null ? null : ['id' => $theme->id, 'name' => $theme->name, 'looks' => $theme->looks->pluck('look_id', 'point')->all(), 'images' => self::imagesOf($theme)];
        });
        if ($row === null) {
            return null;
        }
        $declared = DeclaredLooks::all();
        $row['version'] = self::version();
        $row['looks'] = array_filter($row['looks'], static fn (string $look, string $point): bool => isset($declared[$point]['looks'][$look]), ARRAY_FILTER_USE_BOTH);

        return $row;
    }

    /** The slots a theme can carry a picture in, and the looks each is drawn for. */
    public const IMAGE_SLOTS = ['header_image', 'navbar_image'];
    /** `all` is the one header file of a theme (the panel offers only that); `light` and `dark` are the older pair, still read. */
    public const IMAGE_MODES = ['light', 'dark', 'all'];
    public const IMAGE_MAX_PIXELS = HeaderFile::IMAGE_MAX_PIXELS;

    /** @return array<string,array<string,string>> slot => look => the public link of the picture */
    public static function imagesOf(Theme $theme): array
    {
        $out = [];
        foreach ($theme->images()->get() as $image) {
            $url = Storage::disk('public')->url($image->path);
            if ($image->mode === 'all') {
                // the one header file is the picture of both looks, unless a look has its own (the older pair)
                $out[$image->slot]['light'] ??= $url;
                $out[$image->slot]['dark'] ??= $url;

                continue;
            }
            $out[$image->slot][$image->mode] = $url;
        }

        return $out;
    }

    /** Stores (or replaces) the picture of one slot in one look of a theme; the old file goes. */
    public static function setImage(int $themeId, string $slot, string $mode, UploadedFile $file): void
    {
        $theme = Theme::query()->findOrFail($themeId);
        if (! in_array($slot, self::IMAGE_SLOTS, true) || ! in_array($mode, self::IMAGE_MODES, true)) {
            throw ValidationException::withMessages(['image' => __('themes::admin.image_invalid')]);
        }
        ['ext' => $ext] = HeaderFile::inspect($file);
        $path = $file->storeAs("themes/{$theme->id}", "{$slot}-{$mode}-" . bin2hex(random_bytes(4)) . '.' . $ext, 'public');
        $old = ThemeImage::query()->where(['theme_id' => $theme->id, 'slot' => $slot, 'mode' => $mode])->first();
        ThemeImage::query()->updateOrCreate(['theme_id' => $theme->id, 'slot' => $slot, 'mode' => $mode], ['path' => $path]);
        if ($old !== null && $old->path !== $path) {
            Storage::disk('public')->delete($old->path);
        }
        if ($mode === 'all') {
            // the one file replaces the older pair
            foreach (ThemeImage::query()->where(['theme_id' => $theme->id, 'slot' => $slot])->whereIn('mode', ['light', 'dark'])->get() as $pair) {
                Storage::disk('public')->delete($pair->path);
                $pair->delete();
            }
        }
        self::publish($theme->id);
    }

    /** Takes the header file of a theme away, whatever it is stored as (the one file, or the older light and dark pair). */
    public static function removeHeaderFile(int $themeId): void
    {
        self::removeSlotFile($themeId, 'header_image');
    }

    /** Takes the bottom bar file of a theme away (the bar is drawn as it was without it). */
    public static function removeNavbarFile(int $themeId): void
    {
        self::removeSlotFile($themeId, 'navbar_image');
    }

    private static function removeSlotFile(int $themeId, string $slot): void
    {
        foreach (ThemeImage::query()->where(['theme_id' => $themeId, 'slot' => $slot])->get() as $row) {
            Storage::disk('public')->delete($row->path);
            $row->delete();
        }
        self::publish($themeId);
    }

    /** Takes the picture of one slot in one look away (the file goes with it): the page draws its colours and gradient again. */
    public static function removeImage(int $themeId, string $slot, string $mode): void
    {
        $row = ThemeImage::query()->where(['theme_id' => $themeId, 'slot' => $slot, 'mode' => $mode])->first();
        if ($row !== null) {
            Storage::disk('public')->delete($row->path);
            $row->delete();
        }
        self::publish($themeId);
    }

    /**
     * What the config answer carries under `theme`: the active theme, or an empty one ({id: 0, looks: {}}) when none is active or the
     * themes switch is closed. Never null: an app reads a missing key as "an older server, keep what you have" and an empty theme as
     * "no theme, draw every default".
     *
     * @return array{id:int,name:string,looks:object|array<string,string>,version:string}
     */
    public static function answer(): array
    {
        $payload = FeatureSwitch::isOn('themes') ? self::payload() : null;
        if ($payload === null) {
            return ['id' => 0, 'name' => '', 'looks' => (object) [], 'version' => self::version()];
        }
        $payload['looks'] = (object) $payload['looks'];
        $payload['images'] = (object) ($payload['images'] ?? []);

        return $payload;
    }

    /**
     * Whether the theme in force has colours of its own (a named theme: its `themes.palette` is a palette and not the panel's). With the feature off, or no theme on, the panel's colours are
     * the app's. The panel's colours page asks this through the call `themes.fixed_colors_active`.
     */
    public static function fixedColorsActive(): bool
    {
        $palette = ((array) self::answer()['looks'])['themes.palette'] ?? null;

        return is_string($palette) && $palette !== '' && $palette !== 'classic';
    }

    /**
     * The looks of a theme that no longer resolve (the feature is off, or the look is gone), for the panel to warn about.
     *
     * @return list<array{point:string,look:string}>
     */
    public static function orphans(Theme $theme): array
    {
        $declared = DeclaredLooks::all();
        $out = [];
        foreach ($theme->looks as $row) {
            if (! isset($declared[$row->point]['looks'][$row->look_id])) {
                $out[] = ['point' => $row->point, 'look' => $row->look_id];
            }
        }

        return $out;
    }

    /**
     * The looks a theme picked that ask for another look the theme did not pick: an untested mix. The panel warns, it does not refuse.
     *
     * @param array<string,string> $looks point => look
     * @return list<array{point:string,look:string,needs_point:string,needs:list<string>}>
     */
    public static function mixWarnings(array $looks): array
    {
        $declared = DeclaredLooks::all();
        $out = [];
        foreach ($looks as $point => $look) {
            foreach ($declared[$point]['looks'][$look]['requires'] ?? [] as $needPoint => $needs) {
                $picked = $looks[$needPoint] ?? ($declared[$needPoint]['default'] ?? null);
                if ($needs !== [] && ! in_array($picked, $needs, true)) {
                    $out[] = ['point' => $point, 'look' => $look, 'needs_point' => (string) $needPoint, 'needs' => array_values($needs)];
                }
            }
        }

        return $out;
    }

    /**
     * Creates or updates a theme. A point or a look that no feature declares is refused (a forged post, or a feature that is off). A look that only a
     * ready-made template gives (a client's package) is refused unless [$fromTemplate] says the looks are a template's; the form saves a theme without
     * touching the preset-only looks it already has (it cannot show them, so a point left blank there is kept).
     *
     * @param array<string,string> $looks point => look id (a point left out draws the page's default)
     */
    public static function save(?int $id, string $name, array $looks, bool $fromTemplate = false): Theme
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['name' => __('themes::admin.name_required')]);
        }
        foreach ($looks as $point => $look) {
            if (! is_string($point) || ! is_string($look) || ! DeclaredLooks::has($point, $look) || (! $fromTemplate && DeclaredLooks::isPresetOnly($point, $look))) {
                throw ValidationException::withMessages(['looks' => __('themes::admin.look_unknown', ['point' => (string) $point])]);
            }
        }

        return DB::transaction(function () use ($id, $name, $looks, $fromTemplate): Theme {
            $theme = $id === null ? new Theme() : Theme::query()->findOrFail($id);
            $theme->name = $name;
            $theme->save();
            $kept = [];
            if (! $fromTemplate) {
                foreach ($theme->looks()->get() as $row) {
                    if (DeclaredLooks::isPresetOnly((string) $row->point, (string) $row->look_id)) {
                        $kept[] = (string) $row->point;
                    }
                }
            }
            $theme->looks()->whereNotIn('point', array_merge(array_keys($looks), $kept))->delete();
            foreach ($looks as $point => $look) {
                $theme->looks()->updateOrCreate(['point' => $point], ['look_id' => $look]);
            }
            self::publish($theme->id);

            return $theme;
        });
    }

    /** Makes a theme the one the app is told; under the lock delete() takes, so a theme being deleted cannot be made active. */
    public static function activate(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $service = app(SettingsService::class);
            if (! DB::table('settings')->where('key', self::ACTIVE_KEY)->exists()) {
                $service->set(self::ACTIVE_KEY, '');
            }
            DB::table('settings')->where('key', self::ACTIVE_KEY)->lockForUpdate()->value('value');
            Theme::query()->findOrFail($id);
            $service->set(self::ACTIVE_KEY, (string) $id);
        });
        self::publish($id);
    }

    /** Stops telling the app a theme: it draws every page's default. */
    public static function deactivate(): void
    {
        app(SettingsService::class)->set(self::ACTIVE_KEY, '');
        self::publish(0);
    }

    /** A theme that is on cannot be deleted; the check holds the settings row so two admins cannot race it. */
    public static function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $active = (int) (DB::table('settings')->where('key', self::ACTIVE_KEY)->lockForUpdate()->value('value') ?? 0);
            if ($active === $id) {
                throw ValidationException::withMessages(['theme' => __('themes::admin.cannot_delete_active')]);
            }
            Theme::query()->whereKey($id)->delete();
        });
        // the files go once the rows are gone for good (a rolled-back delete must not leave a theme whose pictures are missing)
        Storage::disk('public')->deleteDirectory("themes/{$id}");
        self::publish($id);
    }

    /** Drops the cached answer of a theme and moves the clock the app compares: called by every write. */
    public static function publish(?int $touchedId = null): void
    {
        if ($touchedId !== null) {
            Cache::forget(self::cacheKey($touchedId));
        }
        settings()->advance([self::VERSION_KEY], \Illuminate\Support\Carbon::now()->timestamp);
        Cache::forget('all_settings');
    }

    /**
     * What the app compares to know the theme answer changed: the clock of the last write plus a fingerprint of what the features declare
     * right now, so a feature switch that opens or closes a point moves it as well (no hook on the switch is needed).
     */
    public static function version(): string
    {
        $declared = [];
        foreach (DeclaredLooks::all() as $point => $d) {
            $declared[$point] = array_keys($d['looks']);
        }
        ksort($declared);

        return (int) (settings()->get(self::VERSION_KEY) ?? 0) . '-' . dechex(crc32(json_encode($declared)));
    }

    private static function cacheKey(int $id): string
    {
        return "themes.theme.{$id}";
    }
}
