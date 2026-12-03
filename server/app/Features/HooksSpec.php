<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Support\Facades\Artisan;

/**
 * The `hooks` slot of feature.json: what a feature asks the base to do at a moment of the install, without the base naming the feature.
 *
 *   "hooks": {"after_any_install": ["medals:sync-kinds"]}
 *
 * `after_any_install` is a list of artisan commands that feature:install runs once, in a PHP process of its own, after the last feature of
 * the plan is installed (so the command sees every feature that is now on). What is refused, and why:
 *  - a command that does not start with the feature's own slug and a colon: a feature cannot run another feature's or the base's command;
 *  - a command the feature's own module does not register (a class under its namespace, or a signature in its Console folder): the hook
 *    would run nothing, or something that is not the feature's;
 *  - a hook other than `after_any_install`, a value that is not a list of strings, and the same command twice.
 */
final class HooksSpec
{
    public const AFTER_ANY_INSTALL = 'after_any_install';

    /**
     * @param mixed $hooks the slot's value
     * @return list<array{code:string,path:string,message:string}>
     */
    public static function problems(mixed $hooks, string $slug, ?string $modulePath, string $namespace): array
    {
        $v = [];
        foreach (is_array($hooks) ? $hooks : [] as $name => $commands) {
            if ($name !== self::AFTER_ANY_INSTALL) {
                $v[] = self::v('hook_unknown', "slots.hooks.{$name}", "'{$name}' is not a hook (the only one is " . self::AFTER_ANY_INSTALL . ')');

                continue;
            }
            if (! is_array($commands) || ! array_is_list($commands)) {
                $v[] = self::v('hook_shape', "slots.hooks.{$name}", 'a hook is a list of artisan command names');

                continue;
            }
            $seen = [];
            foreach ($commands as $i => $cmd) {
                $path = "slots.hooks.{$name}.{$i}";
                if (! is_string($cmd) || ! preg_match('/^[a-z][a-z0-9_-]*:[a-z0-9][a-z0-9:_-]*$/D', $cmd)) {
                    $v[] = self::v('hook_command', $path, 'a hook command is an artisan name like "<slug>:<name>", nothing else (no arguments)');
                } elseif (! str_starts_with($cmd, $slug . ':')) {
                    $v[] = self::v('hook_command_not_own', $path, "command '{$cmd}' must start with '{$slug}:': the feature runs its own commands only");
                } elseif (! self::registeredByModule($cmd, $modulePath, $namespace)) {
                    $v[] = self::v('hook_command_not_registered', $path, "command '{$cmd}' is not registered by this module");
                } elseif (isset($seen[$cmd])) {
                    $v[] = self::v('hook_duplicate', $path, "'{$cmd}' is listed twice");
                }
                if (is_string($cmd)) {
                    $seen[$cmd] = true;
                }
            }
        }

        return $v;
    }

    private static function registeredByModule(string $cmd, ?string $modulePath, string $namespace): bool
    {
        $registered = (array) Artisan::all();
        if (isset($registered[$cmd]) && str_starts_with(get_class($registered[$cmd]), rtrim($namespace, '\\') . '\\')) {
            return true;
        }
        if ($modulePath === null || ! is_dir($modulePath . '/Console')) {
            return false;
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modulePath . '/Console', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php'
                && preg_match('/\$(?:signature|name)\s*=\s*[\'"]' . preg_quote($cmd, '/') . '(?:[\s\'"{])/', (string) file_get_contents($file->getPathname())) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return array{code:string,path:string,message:string} */
    private static function v(string $code, string $path, string $message): array
    {
        return ['code' => $code, 'path' => $path, 'message' => $message];
    }
}
