<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Closure;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A piece of the panel's page that is the same for the same administrator until something it is built from changes (the sidebar:
 * ~45 ms of every full page, drawn row by row through the permission checks, and the panel navigates by pjax so it is only drawn
 * again on a full load - which every save and every delete is).
 *
 * What makes the answer safe to keep:
 *  - the key carries who is asking (id, portal type, parent), the language and the scheme and host the
 *    links of the markup were drawn for, so one
 *    administrator never receives another's markup, and a role the same account holds under another view is another entry;
 *  - the key carries an EPOCH that moves the moment any write touches a table the markup is built from (the menu, the roles and
 *    permissions, the translations, the language list, the feature records), seen at the database connection, so seeders, raw
 *    DB::table() writes, other processes and queue workers move it too, not only code that goes through a model;
 *  - the module switches file's modification time and the code version are in the key (a feature installed or removed, a deploy);
 *  - a short TTL on top, as the net for anything that slips past the above.
 * What it must not be given: markup that depends on the request (the current url, a csrf token, the time). The sidebar marks the
 * active row in the browser.
 *
 * Off with config('app.panel_fragment_cache') = false (env PANEL_FRAGMENT_CACHE=false).
 */
final class PanelFragmentCache
{
    public const TTL_SECONDS = 300;

    private const EPOCH_KEY = 'panel_fragment_epoch';

    private const ADMIN_EPOCH_KEY = 'panel_fragment_admin_epoch:';

    /**
     * tables a cached fragment is built from: a write to any of them moves the epoch. `app_features` closes a feature's screens and hides
     * them from the menu (FeatureScreens::pruneMenuTree), so switching a feature on or off must redraw it.
     */
    private const TABLES = [
        'admin_menu', 'admin_roles', 'admin_permissions', 'admin_role_menu', 'admin_role_permissions', 'admin_role_users',
        'admin_user_permissions', 'feature_panel_rows', 'app_features', 'translation_values',
        'translation_keys', 'languages',
    ];

    /** the database manager the listener is on: a process has one for its whole life, a test boots a new one each time */
    private static ?int $listeningOn = null;

    private static ?string $codeVersion = null;

    /** once per process (Octane keeps the process; a listener added per request would pile up) */
    public static function listen(): void
    {
        $manager = spl_object_id(app('db'));
        if (self::$listeningOn === $manager) {
            return;
        }
        self::$listeningOn = $manager;

        DB::listen(static function ($query): void {
            if (self::touches((string) $query->sql)) {
                // at the statement, for whoever renders in the same transaction...
                self::bump();
                // ...and again once it is COMMITTED: a request on another connection that renders between the two sees the old rows,
                // and would keep that markup under the new epoch for the whole TTL (a permission taken away inside a transaction -
                // laravel-admin saves a role's permissions that way - would stay in the menu for five minutes). Outside a
                // transaction the callback runs at once.
                DB::afterCommit(static fn () => self::bump());
            }
        });
    }

    /**
     * Whether a statement writes to a table the fragments are built from. Any write verb, then the table NAMED anywhere in the
     * statement, comments taken off first: a multi-table `DELETE r FROM admin_role_users r JOIN ...`, an `UPDATE admin_users u JOIN
     * admin_role_users r ... SET r.role_id = ...` and a statement that opens with a block comment are writes to those tables too.
     * Over-triggering (a column called like a table) only costs a redraw; missing a write costs a stale menu.
     */
    public static function touches(string $sql): bool
    {
        $sql = trim((string) preg_replace('~/\*.*?\*/|--[^\r\n]*|#[^\r\n]*~s', ' ', $sql));

        if (! preg_match('/^(?:insert|replace|update|delete|truncate|alter|drop|rename|load\s+data)\b/i', $sql)) {
            return false;
        }

        return (bool) preg_match('/(?<![\w$])`?(?:' . implode('|', self::TABLES) . ')`?(?![\w$])/i', $sql);
    }

    public static function bump(): void
    {
        Cache::forever(self::EPOCH_KEY, (string) hrtime(true));
    }

    /** this administrator's own epoch: a change that concerns only his sidebar (a dot he has seen) draws his fragments again and nobody else's */
    public static function bumpAdmin(int $adminId): void
    {
        Cache::forever(self::ADMIN_EPOCH_KEY . $adminId, (string) hrtime(true));
    }

    public static function epoch(): string
    {
        return (string) (Cache::get(self::EPOCH_KEY) ?? '0');
    }

    /** the markup of $name for the signed-in administrator, drawn by $render the first time and kept until the key changes */
    public static function remember(string $name, Closure $render): string
    {
        $admin = Admin::user();
        if (! $admin || ! config('app.panel_fragment_cache', true)) {
            return (string) $render();
        }

        $key = implode(':', [
            'panel_fragment', $name, (int) $admin->id, (string) ($admin->type ?? ''), (int) ($admin->parent_id ?? 0),
            // the links in the markup are absolute (admin_url(), url()): another domain or scheme is another entry
            md5(request()->getSchemeAndHttpHost()),
            app()->getLocale(),
            self::epoch(), (string) (Cache::get(self::ADMIN_EPOCH_KEY . (int) $admin->id) ?? '0'), self::modulesStamp(), self::codeVersion(),
        ]);

        return (string) Cache::remember($key, self::TTL_SECONDS, static fn () => (string) $render());
    }

    private static function modulesStamp(): string
    {
        $file = (string) (config('modules.activators.file.statuses-file') ?: base_path('modules_statuses.json'));

        return is_file($file) ? (string) filemtime($file) : '0';
    }

    private static function codeVersion(): string
    {
        return self::$codeVersion ??= is_file(base_path('VERSION')) ? trim((string) file_get_contents(base_path('VERSION'))) : '0';
    }
}
