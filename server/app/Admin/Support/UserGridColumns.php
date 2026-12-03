<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Closure;

/**
 * User-list columns: how a FEATURE adds a column to the panel's user lists (the panel's user lists) without the screen naming the feature. The column twin of UserRowActions (same rules).
 *
 *   UserGridColumns::register('action', 'owner', 'Action', function () { return (new ItemAction())->setUserId($this->id)->render(); },
 *       ['add-something-to-user', 'history-something-to-user'], ['users'], 40, 'white-space: nowrap;');
 *
 * Rules:
 *  - a key the base still draws itself (BASE_KEYS) is the base's: a feature registering it is ignored until the base deletes
 *    its own column (and the key from BASE_KEYS) in the same change;
 *  - a key is registered once: another owner taking a registered key is a LogicException at boot; the same owner again
 *    (a provider booting twice in one process) replaces quietly;
 *  - $screens limits the column to these screens (their permission_name); null = every screen the slot is wired to. The
 *    screen filter runs BEFORE the permission, so outside its screens a column is neither drawn nor allowed, not even for '*';
 *  - $permissions: the admin needs ANY of them, or '*'; null = no capability check. Absent capability = no column at all;
 *  - $label is a translation KEY (like ProfileTabs: 'Action'), translated at render time in the admin's language, or a Closure that
 *    returns the finished text (also run at render time). Never pass an already translated string from a provider's boot(): that is the default language;
 *  - $configure (instead of $display): gets ($column, $grid, $screen) and sets the column up itself (a modal, a sort, a cell that differs per screen ...); $prepare gets ($grid) when the column is applied
 *    and may read the page once ($grid->model()->collection(...)) so the rows are not asked one by one;
 *  - $display runs bound to the row model ($this->id ...), exactly like Encore's own column display callbacks;
 *  - $after (a base column key, e.g. 'name'): the column is drawn where the screen calls applyAfter() for that key, so it keeps its
 *    place among the base columns instead of landing at the end; a screen that never calls applyAfter() for that key gets the column at the end, as without $after.
 *  - $before (a base column key) is the same from the other side: the column is drawn where the screen calls applyBefore() for that key;
 *  - $when (a Closure returning bool, run at render time): the column is drawn only while it is true (a column the request asks for ...).
 *    Without $after / $before, columns are appended after the base's own, by $order then key. A column is only a view: whatever it renders keeps its
 *    own authorize() / HandleActionPolicy.
 */
final class UserGridColumns
{
    /** columns the base screens still draw themselves; a feature's own list that draws a key itself reserves it (reserve()) */
    public const BASE_KEYS = [
        'id', 'uid', 'name', 'versions',
        'custom_button2', 'custom_button3',
    ];

    /** @var array<string,string> key => the feature whose own list draws it */
    private static array $reserved = [];

    /** Keys a feature's own user list draws itself: a column registered under one of them is ignored, like a BASE_KEYS one. */
    public static function reserve(array $keys, string $owner): void
    {
        foreach ($keys as $key) {
            self::$reserved[$key] = $owner;
        }
    }

    /** @var array<string,array{owner:string,label:string|Closure,display:Closure,permissions:?array,screens:?array,order:int,style:?string,after:?string}> */
    private static array $columns = [];

    /** @var array<string,array{owner:string,screens:array}> */
    private static array $hidden = [];

    /** @var \WeakMap<object,array<string,true>> per grid: the anchors its screen already drew through applyAfter() */
    private static ?\WeakMap $anchorsCalled = null;

    public static function register(string $key, string $owner, string|Closure $label, ?Closure $display, ?array $permissions = null, ?array $screens = null, int $order = 100, ?string $style = null, ?string $after = null, ?Closure $configure = null, ?Closure $prepare = null, ?string $before = null, ?Closure $when = null): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/D', $key)) {
            throw new \InvalidArgumentException("not a user grid column key: {$key}");
        }
        if (isset(self::$columns[$key]) && self::$columns[$key]['owner'] !== $owner) {
            throw new \LogicException("user grid column '{$key}' is already registered by '" . self::$columns[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        if ($screens === [] || $permissions === []) {
            throw new \InvalidArgumentException("user grid column '{$key}': an empty screen or permission list would show the column nowhere (or to nobody); pass null");
        }
        if ($display === null && $configure === null) {
            throw new \InvalidArgumentException("user grid column '{$key}': give a display or a configure");
        }
        self::$columns[$key] = ['owner' => $owner, 'label' => $label, 'display' => $display, 'permissions' => $permissions, 'screens' => $screens, 'order' => $order, 'configure' => $configure, 'prepare' => $prepare, 'style' => $style, 'after' => $after, 'before' => $before, 'when' => $when];
    }

    /**
     * Add the feature columns this admin may see. Called from the screen's grid() after the base's own columns.
     *
     * @param  object  $grid  the Encore grid (anything with column(string, string): object that has display(Closure))
     * @param  string  $screen  the screen's permission_name ('users', 'free-users', 'users-extra')
     * @param  object|null  $admin  the panel user (anything with can(string): bool)
     */
    public static function apply(object $grid, string $screen, ?object $admin, ?string $anchor = null, string $edge = 'after'): void
    {
        self::$anchorsCalled ??= new \WeakMap();
        $called = self::$anchorsCalled[$grid] ?? [];
        if ($anchor !== null) {
            $called[$edge . ':' . $anchor] = true;
            self::$anchorsCalled[$grid] = $called;
        }
        $keys = array_keys(self::$columns);
        usort($keys, fn ($a, $b) => [self::$columns[$a]['order'], $a] <=> [self::$columns[$b]['order'], $b]);

        foreach ($keys as $key) {
            if (in_array($key, self::BASE_KEYS, true) || isset(self::$reserved[$key])) {
                continue;
            }
            $c = self::$columns[$key];
            if (! \App\Support\FeatureSwitch::ownerOn($c['owner'])) {
                continue;
            }
            if ($anchor === null
                ? (($c['after'] !== null && isset($called['after:' . $c['after']])) || ($c['before'] !== null && isset($called['before:' . $c['before']])))
                : ($edge === 'after' ? $c['after'] !== $anchor : $c['before'] !== $anchor)) {
                continue;
            }
            if ($c['when'] !== null && ! ($c['when'])()) {
                continue;
            }
            if ($c['screens'] !== null && ! in_array($screen, $c['screens'], true)) {
                continue;
            }
            if (! self::allowed($c['permissions'], $admin)) {
                continue;
            }
            // the label is resolved now, at render time, in the admin's language: a string is a translation key (like ProfileTabs),
            // a Closure builds its own text. Translating at boot would pick the default language before the request's
            $label = $c['label'] instanceof Closure ? (string) ($c['label'])() : __($c['label']);
            if ($c['prepare'] !== null) {
                ($c['prepare'])($grid);
            }
            $column = $grid->column($key, $label);
            if ($c['configure'] !== null) {
                ($c['configure'])($column, $grid, $screen);
            } else {
                $column->display($c['display']);
            }
            if ($c['style'] !== null) {
                $column->style($c['style']);
            }
        }
    }

    /**
     * The columns registered with $after = $anchor: call it from the screen right after the base column $anchor. A column whose
     * anchor the screen never draws falls back to the end of the grid with the others (apply()), never disappears.
     */
    public static function applyAfter(object $grid, string $screen, ?object $admin, string $anchor): void
    {
        self::apply($grid, $screen, $admin, $anchor);
    }

    /**
     * A column key the screen keeps out of its export and hides from an admin who cannot edit the list (the screen's $hiddenColumns): the
     * feature that owns the column says so, the screen asks hiddenKeys() once.
     */
    public static function hide(string $key, string $owner, array $screens): void
    {
        self::$hidden[$key] = ['owner' => $owner, 'screens' => $screens];
    }

    /** @return list<string> */
    public static function hiddenKeys(string $screen): array
    {
        return array_keys(array_filter(self::$hidden, fn (array $h) => in_array($screen, $h['screens'], true) && \App\Support\FeatureSwitch::ownerOn($h['owner'])));
    }

    /** The columns registered with $before = $anchor: call it from the screen right before the base column $anchor. */
    public static function applyBefore(object $grid, string $screen, ?object $admin, string $anchor): void
    {
        self::apply($grid, $screen, $admin, $anchor, 'before');
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        return array_map(fn ($c) => $c['owner'], self::$columns);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$columns = [];
        self::$hidden = [];
        self::$reserved = [];
    }

    private static function allowed(?array $permissions, ?object $admin): bool
    {
        if ($permissions === null) {
            return true;
        }
        if ($admin === null) {
            return false;
        }
        if ($admin->can('*')) {
            return true;
        }
        foreach ($permissions as $p) {
            if ($admin->can($p)) {
                return true;
            }
        }

        return false;
    }
}
