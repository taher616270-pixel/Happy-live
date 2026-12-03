<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Closure;

/**
 * Columns a FEATURE adds to the roles grid (admin/auth/roles) without the base naming it: the rewards a role gives, for one. The grid draws
 * the base columns, then these, by $order then key.
 *
 *   RoleGridColumns::register('extra', 'owner', 'Extra', fn () => '<a href="...">...</a>', 'browse-extra');
 *
 *  - $label is a translation KEY, translated when the grid is drawn;
 *  - $display runs bound to the role row ($this->id, $this->slug) like Encore's column callbacks and returns finished, escaped HTML;
 *  - $permission: the admin needs it or '*'; null = no capability check. A column the admin may not see is not drawn at all;
 *  - a key is registered once; another owner taking it is a LogicException at boot, the same owner again replaces quietly.
 * A column is only a view: whatever it links to keeps its own gate.
 */
final class RoleGridColumns
{
    /** @var array<string,array{owner:string,label:string,display:Closure,permission:?string,order:int}> */
    private static array $columns = [];

    public static function register(string $key, string $owner, string $label, Closure $display, ?string $permission = null, int $order = 100): void
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $key)) {
            throw new \InvalidArgumentException("not a role grid column key: {$key}");
        }
        if (isset(self::$columns[$key]) && self::$columns[$key]['owner'] !== $owner) {
            throw new \LogicException("role grid column '{$key}' is already registered by '" . self::$columns[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$columns[$key] = ['owner' => $owner, 'label' => $label, 'display' => $display, 'permission' => $permission, 'order' => $order];
    }

    /** Add the columns this admin may see to the grid (anything with column(string,string): object that has display(Closure)). */
    public static function apply(object $grid, ?object $admin): void
    {
        $keys = array_keys(self::$columns);
        usort($keys, fn ($a, $b) => [self::$columns[$a]['order'], $a] <=> [self::$columns[$b]['order'], $b]);

        foreach ($keys as $key) {
            $column = self::$columns[$key];
            if (! \App\Support\FeatureSwitch::ownerOn($column['owner'])) {
                continue;
            }
            if ($column['permission'] !== null && ! ($admin && ($admin->can('*') || $admin->can($column['permission'])))) {
                continue;
            }
            $grid->column('x_' . $key, __($column['label']))->display($column['display']);
        }
    }

    /** for tests: the registry starts empty again */
    public static function flush(): void
    {
        self::$columns = [];
    }
}
