<?php

namespace App\Support;

/**
 * The columns of `user_settings` and who owns each (database/schema/user-settings-columns.json, the same shape as users-columns.json).
 *
 * The base owns the row (id, user_id, the timestamps). Every switch on it belongs to the feature that reads it: that feature declares the column
 * in Modules/<X>/Database/user-settings-columns.json and switches it on from its provider with enable(). A feature that is not installed enables
 * nothing, so the base writes, defaults and answers only the columns of the installed ones:
 *
 *   - UserObserver::created writes the row with defaults()
 *   - the screens that answer a switch do it through UserPayload::extend, the feature's own
 */
final class UserSettingColumns
{
    /** @var array<string,array<string,mixed>>|null */
    private static ?array $registry = null;

    /** @var array<string,true> */
    private static array $enabled = [];

    /** @return array<string,array<string,mixed>> name => spec, base columns first, then each module's */
    public static function registry(): array
    {
        if (self::$registry !== null) {
            return self::$registry;
        }
        $files = glob(base_path('Modules/*/Database/user-settings-columns.json')) ?: [];
        sort($files);
        array_unshift($files, base_path('database/schema/user-settings-columns.json'));
        $columns = [];
        foreach ($files as $file) {
            $columns += json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR)['columns'] ?? [];
        }

        return self::$registry = $columns;
    }

    /** A feature switches its own columns on (from its provider's boot). */
    public static function enable(string $owner): void
    {
        self::$enabled[$owner] = true;
    }

    /** @return list<string> the columns of one owner, or all of them */
    public static function names(?string $owner = null): array
    {
        return array_keys(array_filter(self::registry(), fn (array $spec) => $owner === null || $spec['owner'] === $owner));
    }

    /** @return array<string,int|string|null> column => the value a new row gets, for the columns of the installed features */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::registry() as $name => $spec) {
            if (isset(self::$enabled[$spec['owner']])) {
                $default = $spec['default'];
                $out[$name] = is_numeric($default) ? (int) $default : $default;
            }
        }

        return $out;
    }

    public static function flush(): void
    {
        self::$registry = null;
        self::$enabled = [];
    }
}
