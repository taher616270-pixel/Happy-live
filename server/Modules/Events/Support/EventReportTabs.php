<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Closure;
use Encore\Admin\Grid;
use InvalidArgumentException;
use LogicException;

/**
 * The tabs of the event reports screen. Each event add-on registers the tab of its own prize report from its provider, so the events
 * feature names none of them:
 *
 *   EventReportTabs::register('pk_event', 'admin.pk_event', 20, 'pk_event', fn (string $permission): Grid => ...);
 *
 * The screen is driven by `?name=`, which is attacker-controlled: the registered names are the ONLY thing that reaches a grid factory
 * (see EventReportController::grid()). A tab nobody registered is a 404.
 */
final class EventReportTabs
{
    /** @var array<string, array{label: string, order: int, owner: string, grid: Closure}> */
    private static array $tabs = [];

    /** @param Closure(string): Grid $grid builds the tab's grid; receives the screen's permission name */
    public static function register(string $name, string $label, int $order, string $owner, Closure $grid): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $name)) {
            throw new InvalidArgumentException("EventReportTabs: '{$name}' is not a tab name");
        }
        if (isset(self::$tabs[$name]) && self::$tabs[$name]['owner'] !== $owner) {
            throw new LogicException("EventReportTabs: '{$name}' is already registered by '" . self::$tabs[$name]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$tabs[$name] = ['label' => $label, 'order' => $order, 'owner' => $owner, 'grid' => $grid];
    }

    /** @return array<string, array{label: string, order: int, owner: string, grid: Closure}> name => tab, in tab order */
    public static function all(): array
    {
        $tabs = self::$tabs;
        uksort($tabs, fn (string $a, string $b) => [$tabs[$a]['order'], $a] <=> [$tabs[$b]['order'], $b]);

        return $tabs;
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::all());
    }

    public static function first(): ?string
    {
        return self::names()[0] ?? null;
    }

    public static function grid(string $name, string $permission): Grid
    {
        return (self::$tabs[$name]['grid'])($permission);
    }

    public static function forget(string $name, string $owner): void
    {
        if ((self::$tabs[$name]['owner'] ?? null) === $owner) {
            unset(self::$tabs[$name]);
        }
    }
}
