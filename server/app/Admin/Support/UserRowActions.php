<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Closure;
use Encore\Admin\Actions\RowAction;
use Illuminate\Http\Request;

/**
 * User-row buttons: how a FEATURE adds a button to a row of the panel's user lists (Admin UserController, FreeUserController
 * and the lists a feature adds) without the screen naming the feature. Pass the screen's permission_name as a captured variable:
 * Encore calls a grid callback bound to the row-actions displayer, so `$this` there is not the controller.
 *
 *   UserRowActions::register('switch', 'owner', fn ($row, Request $r) => new SwitchAction(), 'switch', 40);
 *
 * Rules (same as ProfileTabs):
 *  - a key the base still draws itself (BASE_KEYS) is the base's: a feature registering it is ignored until the base deletes
 *    its own button (and the key from BASE_KEYS) in the same change;
 *  - a key is registered once: another owner taking a registered key is a LogicException at boot; the same owner again (a
 *    provider booting twice in one process) replaces quietly;
 *  - $permission is the PREFIX of the capability ('kick-example-switch'); the screen's permission_name is appended
 *    ("kick-example-switch-users"). The admin needs it or '*'; without it the button is neither drawn nor built. null = no
 *    capability check (the base's own buttons that have none);
 *  - $when(row) decides per row (example_id >= 1 ...); false = no button;
 *  - $screens limits the button to these screens (their permission_name: 'users', 'free-users' ...); null = every screen
 *    the slot is wired to. Even '*' does not see it on a screen outside the list: the list is where the product shows it, not who may;
 *  - $make builds the button; null = no button. It must not keep state on itself: the worker lives for thousands of requests.
 * A button is only a view of an action: running it still goes through the action's own authorize() and HandleActionPolicy.
 */
final class UserRowActions
{
    /** buttons the base screens still draw themselves */
    public const BASE_KEYS = [
        'ban-user',
        'status-user',
    ];

    /** @var array<string,array{owner:string,make:Closure,permission:?string,order:int,when:?Closure,screens:?array}> */
    private static array $buttons = [];

    public static function register(string $key, string $owner, Closure $make, ?string $permission = null, int $order = 100, ?Closure $when = null, ?array $screens = null): void
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $key)) {
            throw new \InvalidArgumentException("not a user row action key: {$key}");
        }
        if (isset(self::$buttons[$key]) && self::$buttons[$key]['owner'] !== $owner) {
            throw new \LogicException("user row action '{$key}' is already registered by '" . self::$buttons[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        if ($screens !== null && $screens === []) {
            throw new \InvalidArgumentException("user row action '{$key}': an empty screen list would show the button nowhere; pass null for every screen");
        }
        self::$buttons[$key] = ['owner' => $owner, 'make' => $make, 'permission' => $permission, 'order' => $order, 'when' => $when, 'screens' => $screens];
    }

    /**
     * Add the feature buttons this admin may use on this row. Called from `$grid->actions(function ($actions) { ... })`
     * after the base's own buttons.
     *
     * @param  object  $actions  the grid's row actions (anything with add(RowAction))
     * @param  object  $row  the row's model
     * @param  string  $screenPermission  the screen's permission_name ('users', 'free-users', ...)
     * @param  object|null  $admin  the panel user (anything with can(string): bool)
     */
    public static function apply(object $actions, object $row, string $screenPermission, ?object $admin, ?Request $request = null): void
    {
        $request ??= request();
        $keys = array_keys(self::$buttons);
        usort($keys, fn ($a, $b) => [self::$buttons[$a]['order'], $a] <=> [self::$buttons[$b]['order'], $b]);

        foreach ($keys as $key) {
            if (in_array($key, self::BASE_KEYS, true)) {
                continue;
            }
            $b = self::$buttons[$key];
            if (! \App\Support\FeatureSwitch::ownerOn($b['owner'])) {
                continue;
            }
            if ($b['screens'] !== null && ! in_array($screenPermission, $b['screens'], true)) {
                continue;
            }
            if (! self::allowed($b['permission'], $screenPermission, $admin)) {
                continue;
            }
            if ($b['when'] !== null && ! ($b['when'])($row)) {
                continue;
            }
            $button = ($b['make'])($row, $request);
            if ($button instanceof RowAction) {
                $actions->add($button);
            }
        }
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        return array_map(fn ($b) => $b['owner'], self::$buttons);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$buttons = [];
    }

    private static function allowed(?string $permission, string $screenPermission, ?object $admin): bool
    {
        if ($permission === null) {
            return true;
        }

        return $admin !== null && ($admin->can($permission . '-' . $screenPermission) || $admin->can('*'));
    }
}
