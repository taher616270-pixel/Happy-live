<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The `remove` key of feature.json:
 *
 *   "remove": {
 *     "preflight": [{"command": "<slug>:remove-preflight", "blocking": true}],
 *     "warnings":  [{"id": "scope_widens", "key": "<slug>::remove.scope_widens"}]
 *   }
 *
 * A preflight command is read-only (exit 0 = nothing pending); `blocking:false` only prints. A warning is a
 * consequence the buyer must accept by id (`feature:remove --accept=scope_widens`) before anything changes.
 */
final class RemoveSpec
{
    /** @return list<array{code:string,path:string,message:string}> */
    public static function problems(mixed $remove, string $slug): array
    {
        $v = [];
        if (! is_array($remove) || ($remove !== [] && array_is_list($remove))) {
            return [self::v('remove_shape', 'remove', 'remove must be an object')];
        }
        foreach (array_keys($remove) as $k) {
            if (! in_array($k, ['preflight', 'warnings'], true)) {
                $v[] = self::v('remove_unknown_key', "remove.{$k}", "unknown key '{$k}' in remove (allowed: preflight, warnings)");
            }
        }
        $seen = [];
        foreach (self::items($remove, 'preflight') as $i => $p) {
            $cmd = is_array($p) ? ($p['command'] ?? null) : null;
            if (! is_string($cmd) || ! str_starts_with($cmd, $slug . ':') || ! preg_match('/^[a-z][a-z0-9_]*:[a-z0-9:_-]+$/D', $cmd)) {
                $v[] = self::v('remove_preflight_command', "remove.preflight.{$i}.command", "a preflight command must be a registered artisan name starting with '{$slug}:'");
            } elseif (isset($seen[$cmd])) {
                $v[] = self::v('remove_preflight_duplicate', "remove.preflight.{$i}.command", "preflight '{$cmd}' appears twice");
            }
            $seen[(string) $cmd] = true;
            if (! is_array($p) || ! is_bool($p['blocking'] ?? null)) {
                $v[] = self::v('remove_preflight_blocking', "remove.preflight.{$i}.blocking", 'blocking must be true or false, stated explicitly');
            }
        }
        $ids = [];
        foreach (self::items($remove, 'warnings') as $i => $w) {
            $id = is_array($w) ? ($w['id'] ?? null) : null;
            $key = is_array($w) ? ($w['key'] ?? null) : null;
            if (! is_string($id) || ! preg_match('/^[a-z][a-z0-9_]{1,40}$/D', $id)) {
                $v[] = self::v('remove_warning_id', "remove.warnings.{$i}.id", 'warning id must be lowercase snake_case');
            } elseif (isset($ids[$id])) {
                $v[] = self::v('remove_warning_duplicate', "remove.warnings.{$i}.id", "warning id '{$id}' appears twice");
            }
            $ids[(string) $id] = true;
            if (! is_string($key) || ! str_starts_with($key, $slug . '::') || strlen($key) <= strlen($slug) + 2) {
                $v[] = self::v('remove_warning_key', "remove.warnings.{$i}.key", "warning text must be a translation key like '{$slug}::...', never free text");
            }
        }

        return $v;
    }

    /** @return array<int|string,mixed> */
    private static function items(array $remove, string $name): array
    {
        $x = $remove[$name] ?? [];

        return is_array($x) && ($x === [] || array_is_list($x)) ? $x : [['__not_a_list' => true]];
    }

    /** @return array{code:string,path:string,message:string} */
    private static function v(string $code, string $path, string $message): array
    {
        return ['code' => $code, 'path' => $path, 'message' => $message];
    }
}
