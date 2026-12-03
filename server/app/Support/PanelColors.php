<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The app's colours. The panel owns SIX of them (primary, secondary, background, card, text, header), in the light look; every
 * other colour the app paints with, light and dark, is computed from the six by PanelPalette. Nothing in this class (or in the
 * controllers that serve the colours) is a colour: the six and the value a fresh install starts from are DATA, database/data/panel-colors.json
 * (the file the migration seeds from and the "back to default" button reads).
 *
 * A value lives in the settings table under palette_<role>. Every reader goes through six(), which judges each stored value on its
 * own: a row that is missing, blank, or not a colour (the generic settings savers can write any text under any key) falls back to the
 * default of THAT colour, so the colours API never answers an empty or broken colour, and one bad row cannot blank the rest.
 *
 * A colour the admin types that would be hard to read (text close to the page colour, a pale primary under the bottom bar) is NOT
 * refused: the palette moves it until it reads (PanelPalette), so the app is readable for any six values and the admin is never blocked.
 */
final class PanelColors
{
    // the same forms the panel's colour field accepts (panel-kit.js hexOf): the # is optional, #RGB is #RRGGBB
    private const OPAQUE = '/^#?([0-9A-Fa-f]{6})$/D';
    private const SHORT = '/^#?([0-9A-Fa-f])([0-9A-Fa-f])([0-9A-Fa-f])$/D';

    /** how many palettes resolved() keeps: the six of the moment and a few earlier ones, then it starts over */
    private const MEMO_SIZE = 8;

    /** @var array<string, mixed>|null */
    private static ?array $definition = null;

    /**
     * @var array<string, array{light: array<string, string>, dark: array<string, string>}> the palette of a six, by the six
     *
     * The key is the six themselves, never a version or a flag, so a six that changes (saved here, or by another worker) is a miss: nothing
     * has to invalidate it, and a long-lived worker (Octane) that keeps this between requests never answers colours the panel has moved on from.
     */
    private static array $resolved = [];

    /** @return array<string, mixed> the data file: ['inputs' => [colour => ['label', 'hint', 'default']]] */
    public static function definition(): array
    {
        if (self::$definition === null) {
            self::$definition = json_decode((string) file_get_contents(database_path('data/panel-colors.json')), true, 512, JSON_THROW_ON_ERROR);
        }

        return self::$definition;
    }

    /** @return list<string> the six, in the order the panel shows them */
    public static function roles(): array
    {
        return array_keys(self::definition()['inputs']);
    }

    /** @return array<string, array{label: string, hint: string}> */
    public static function describe(): array
    {
        $out = [];
        foreach (self::definition()['inputs'] as $role => $row) {
            $out[$role] = ['label' => $row['label'], 'hint' => $row['hint']];
        }

        return $out;
    }

    public static function key(string $role): string
    {
        return 'palette_' . $role;
    }

    /** whether $key is the row of one of the six: only this class's save() writes it, the generic savers of the panel never do (SettingsService::withoutProtectedSettingKeys) */
    public static function isColorKey(string $key): bool
    {
        return in_array(strtolower($key), array_map([self::class, 'key'], self::roles()), true);
    }

    public static function isRole(string $role): bool
    {
        return isset(self::definition()['inputs'][$role]);
    }

    /** The value in its stored spelling (upper-case #RRGGBB) when it is a colour, else null. */
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (preg_match(self::OPAQUE, $value, $m) === 1) {
            return '#' . strtoupper($m[1]);
        }
        if (preg_match(self::SHORT, $value, $m) === 1) {
            return strtoupper('#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
        }

        return null;
    }

    /** @return array<string, string> role => hex, the shipped values */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::definition()['inputs'] as $role => $row) {
            $out[$role] = strtoupper((string) $row['default']);
        }

        return $out;
    }

    /** @return array<string, string> role => hex, the six as stored, never blank */
    public static function six(): array
    {
        $keys = [];
        foreach (self::roles() as $role) {
            $keys[self::key($role)] = $role;
        }
        $stored = DB::table('settings')->whereIn('key', array_keys($keys))->pluck('value', 'key');

        $out = self::defaults();
        foreach (self::roles() as $role) {
            $value = self::normalize($stored[self::key($role)] ?? null);
            if ($value !== null) {
                $out[$role] = $value;
            }
        }

        return $out;
    }

    /**
     * @return array{light: array<string, string>, dark: array<string, string>} every role the app paints with, both looks
     *
     * The six are read each time (one query); the palette worked out from them (a few milliseconds for the shipped six, tens of them for a
     * dark card under a light page) is worked out once per six: every panel page and every push asks.
     */
    public static function resolved(): array
    {
        $six = self::six();
        $key = implode(',', $six);

        if (! isset(self::$resolved[$key])) {
            if (count(self::$resolved) >= self::MEMO_SIZE) {
                self::$resolved = [];
            }
            self::$resolved[$key] = PanelPalette::compute($six);
        }

        return self::$resolved[$key];
    }

    /**
     * Validate a whole submission and store it, or store nothing.
     *
     * @param  array<string, mixed>  $input  role => value; a role that is absent is left as it is
     * @return array<string, string> errors keyed by role (empty when saved)
     */
    public static function save(array $input): array
    {
        $errors = [];
        $changes = [];
        $current = self::six();

        foreach ($input as $role => $value) {
            if (! is_string($role) || ! self::isRole($role)) {
                $errors[(string) $role] = 'unknown color';
                continue;
            }
            $hex = self::normalize($value);
            if ($hex === null) {
                $errors[$role] = 'invalid color';
                continue;
            }
            if ($current[$role] !== $hex) {
                $changes[self::key($role)] = $hex;
            }
        }

        if ($errors !== [] || $changes === []) {
            return $errors;
        }

        DB::transaction(function () use ($changes): void {
            foreach ($changes as $key => $hex) {
                Setting::updateOrCreate(['key' => $key], ['value' => $hex]);
            }
        });
        self::publish();

        return [];
    }

    /** The six go back to the shipped values: their rows are rewritten with the defaults. */
    public static function reset(): void
    {
        DB::transaction(function (): void {
            foreach (self::defaults() as $role => $hex) {
                Setting::updateOrCreate(['key' => self::key($role)], ['value' => $hex]);
            }
        });
        self::publish();
    }

    /**
     * The colour keys the API still serves under their old names, taken from the light look (one source of truth).
     *
     * @param  array{light: array<string, string>, dark: array<string, string>}  $resolved
     * @return array<string, string>
     */
    public static function legacy(array $resolved): array
    {
        $light = $resolved['light'];

        return [
            'app_primary_color' => $light['primary'],
            'app_secondary_color' => $light['secondary'],
            'bottom_nav_bottom_color' => $light['nav_background'],
            'bottom_nav_active_color' => $light['nav_active'],
            'bottom_nav_inactive_color' => $light['nav_inactive'],
            'text_header_color' => $light['on_header'],
            'button_text_color' => $light['on_primary'],
            'text_primary_color' => $light['text'],
            'text_secondary_color' => $light['text_secondary'],
            'icon_color' => $light['icon'],
            'card_color' => $light['card'],
        ];
    }

    /**
     * The app refetches the colours once: the version the colours blob is keyed on (and the one app-check compares a phone's stamps with: colors,
     * color_time and background) moves forward, strictly. Every writer of it comes here: a save of the six in the panel, "back to default", and
     * SettingObserver, which covers every other way a colour row or a bottom-bar icon gets written. Two saves in the same second used to leave it
     * where it was.
     */
    public static function publish(): void
    {
        settings()->advance(['colors_updated_at'], Carbon::now()->timestamp);
        Cache::forget('all_settings');
    }
}
