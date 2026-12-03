<?php

declare(strict_types=1);

namespace App\Admin\Support;

use InvalidArgumentException;
use LogicException;

/**
 * SLOT: the row actions a feature's screen shows inside a portal and that the portal's own
 * `_handle_action_` may therefore run. A portal runs only the actions its own screens render, each on the one model its grid is built on
 * (PortalHandleController); the portal's own list names what the portal itself draws, and what another feature draws inside it is registered
 * here by that feature, from its provider - so the portal never names another feature's action and a feature that is not installed adds
 * nothing (an action nobody lists is refused as "not allowed on this portal").
 *
 *   PortalHandleActions::register;
 *
 * `$portal` is the key the portal's controller answers in portalKey() (the key the portal registered). An action maps to the model class its grid posts,
 * or null for an action not bound to a row. The entries live in the class (static), so every instance sees the same ones; flush() is for tests.
 * The same entry registered again replaces quietly (a provider booting twice in one process); the same action with another model is a
 * LogicException at boot, never a silent widening.
 */
final class PortalHandleActions
{
    /** @var array<string, array<class-string, class-string|null>> */
    private static array $actions = [];

    /** @param array<class-string, class-string|null> $actions */
    public static function register(string $portal, array $actions): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $portal)) {
            throw new InvalidArgumentException("PortalHandleActions: '{$portal}' is not a portal key");
        }

        foreach ($actions as $action => $model) {
            if (! is_string($action) || ($model !== null && ! is_string($model))) {
                throw new InvalidArgumentException("PortalHandleActions({$portal}): an action maps to a model class or null");
            }
            if (array_key_exists($action, self::$actions[$portal] ?? []) && self::$actions[$portal][$action] !== $model) {
                throw new LogicException("PortalHandleActions: {$action} is already listed for '{$portal}' on another model");
            }
        }

        self::$actions[$portal] = array_replace(self::$actions[$portal] ?? [], $actions);
    }

    /** @return array<class-string, class-string|null> */
    public static function for(string $portal): array
    {
        return self::$actions[$portal] ?? [];
    }

    public static function flush(): void
    {
        self::$actions = [];
    }
}
