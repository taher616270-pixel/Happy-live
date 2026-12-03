<?php

declare(strict_types=1);

namespace App\Admin\Support;

use InvalidArgumentException;
use LogicException;

/**
 * P1 (ports backlog): where a FEATURE declares what the panel's shared executors (_handle_action_, _handle_selectable_,
 * _handle_renderable_, _handle_form_ and the generic Delete) may run for its screens.
 *
 * HandleActionPolicy keeps the lists the BASE panel owns (its own screens). Everything a feature owns is registered here
 * from the feature's service provider, so the base never names a feature class and a feature that is not installed has no
 * entry at all (an action nothing registers is refused as "not rendered by any screen of this panel").
 *
 *   HandleActionRegistry::register('things', [
 *       'actions'           => [AcceptThingAction::class => ['models' => [Thing::class], 'permissions' => null]],
 *       'selectables'       => [Things::class => ['things']],
 *       'renderables'       => [],
 *       'forms'             => [],
 *       'deletePermissions' => [Thing::class => 'things'],       // string, or [permission_name => filter] as in the policy
 *       'platformOnlyModels'=> [],
 *       'neverDeletableModels' => [],   // money rows: refused by the generic delete for every admin, platform admins included
 *
 * neverDeletableModels covers the generic delete action (HandleActionPolicy::refusal) ONLY, matched case-insensitively and with or
 * without a leading backslash. The REST route `DELETE /admin/<resource>/<id>` (the grid's delete button, BatchDelete) does not go
 * through this list: a model registered here must also make its own REST destroy refuse, on its own.
 *   ]);
 *
 * Fail-closed on purpose: a class can be listed once, by one owner, and never by both the base list and a feature (the
 * second claim throws at boot instead of silently widening or narrowing the first); the shape is checked here so a typo
 * cannot become "permissions: nothing required".
 */
final class HandleActionRegistry
{
    private const KEYS = ['actions', 'selectables', 'renderables', 'forms', 'deletePermissions', 'platformOnlyModels', 'neverDeletableModels'];

    /** @var array{actions: array<string,array>, selectables: array<string,list<string>>, renderables: array<string,list<string>>, forms: array<string,list<string>>, deletePermissions: array<string,string|array>, platformOnlyModels: list<string>, neverDeletableModels: list<string>} */
    private static array $merged = ['actions' => [], 'selectables' => [], 'renderables' => [], 'forms' => [], 'deletePermissions' => [], 'platformOnlyModels' => [], 'neverDeletableModels' => []];

    /** @var array<string,string> "<list>:<class>" => slug that listed it */
    private static array $listedBy = [];

    /** @param array<string,mixed> $spec */
    public static function register(string $slug, array $spec): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $slug)) {
            throw new InvalidArgumentException("HandleActionRegistry: '{$slug}' is not a feature slug");
        }
        if (($unknown = array_diff(array_keys($spec), self::KEYS)) !== []) {
            throw new InvalidArgumentException("HandleActionRegistry({$slug}): unknown list " . implode(', ', $unknown));
        }

        $staged = [];
        foreach ($spec['actions'] ?? [] as $class => $rule) {
            $staged[] = ['actions', self::cls($slug, $class), self::actionRule($slug, $class, $rule)];
        }
        foreach (['selectables', 'renderables', 'forms'] as $list) {
            foreach ($spec[$list] ?? [] as $class => $names) {
                $staged[] = [$list, self::cls($slug, $class), self::names($slug, $class, $names)];
            }
        }
        foreach ($spec['deletePermissions'] ?? [] as $model => $owner) {
            $staged[] = ['deletePermissions', self::cls($slug, $model), self::deleteOwner($slug, $model, $owner)];
        }
        foreach ($spec['platformOnlyModels'] ?? [] as $i => $model) {
            $staged[] = ['platformOnlyModels', self::cls($slug, $model), true];
        }
        foreach ($spec['neverDeletableModels'] ?? [] as $model) {
            $staged[] = ['neverDeletableModels', self::cls($slug, $model), true];
        }

        foreach ($staged as [$list, $class]) {
            // the same feature registering the same class again (its provider booting twice in one process: every test builds an app
            // and the static lists live on) replaces quietly; another feature taking a registered class is the conflict.
            if (isset(self::$listedBy["{$list}:{$class}"]) && self::$listedBy["{$list}:{$class}"] !== $slug) {
                throw new LogicException("HandleActionRegistry: {$class} is already listed in '{$list}' by '" . self::$listedBy["{$list}:{$class}"] . "' (second claim by '{$slug}')");
            }
            if (self::baseLists($list, $class)) {
                throw new LogicException("HandleActionRegistry: {$class} is still listed in HandleActionPolicy's '{$list}': move the line out of the base list when '{$slug}' registers it");
            }
        }

        foreach ($staged as [$list, $class, $value]) {
            self::$listedBy["{$list}:{$class}"] = $slug;
            if ($list === 'platformOnlyModels' || $list === 'neverDeletableModels') {
                if (! in_array($class, self::$merged[$list], true)) {
                    self::$merged[$list][] = $class;
                }
            } else {
                self::$merged[$list][$class] = $value;
            }
        }
    }

    public static function actions(): array { return self::$merged['actions']; }
    public static function selectables(): array { return self::$merged['selectables']; }
    public static function renderables(): array { return self::$merged['renderables']; }
    public static function forms(): array { return self::$merged['forms']; }
    public static function deletePermissions(): array { return self::$merged['deletePermissions']; }
    public static function platformOnlyModels(): array { return self::$merged['platformOnlyModels']; }
    public static function neverDeletableModels(): array { return self::$merged['neverDeletableModels']; }

    /** which feature listed this class (tests, and the feature remover) */
    public static function listedBy(string $list, string $class): ?string
    {
        return self::$listedBy["{$list}:{$class}"] ?? null;
    }

    public static function flush(): void
    {
        self::$merged = ['actions' => [], 'selectables' => [], 'renderables' => [], 'forms' => [], 'deletePermissions' => [], 'platformOnlyModels' => [], 'neverDeletableModels' => []];
        self::$listedBy = [];
    }

    private static function baseLists(string $list, string $class): bool
    {
        return match ($list) {
            'actions' => array_key_exists($class, HandleActionPolicy::ACTIONS),
            'selectables' => array_key_exists($class, HandleActionPolicy::SELECTABLES),
            'renderables' => array_key_exists($class, HandleActionPolicy::RENDERABLES),
            'forms' => array_key_exists($class, HandleActionPolicy::FORMS),
            'deletePermissions' => array_key_exists($class, HandleActionPolicy::DELETE_PERMISSIONS),
            'platformOnlyModels' => in_array($class, HandleActionPolicy::PLATFORM_ADMIN_ONLY_MODELS, true),
            'neverDeletableModels' => false,
        };
    }

    private static function cls(string $slug, mixed $class): string
    {
        if (! is_string($class) || ! preg_match('/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)+$/D', $class)) {
            throw new InvalidArgumentException("HandleActionRegistry({$slug}): '" . (is_scalar($class) ? $class : gettype($class)) . "' is not a fully qualified class name");
        }

        return ltrim($class, '\\');
    }

    /** @return array{models: ?list<string>, permissions: ?list<string>} */
    private static function actionRule(string $slug, string $class, mixed $rule): array
    {
        if (! is_array($rule) || array_diff(array_keys($rule), ['models', 'permissions']) !== [] || ! array_key_exists('models', $rule) || ! array_key_exists('permissions', $rule)) {
            throw new InvalidArgumentException("HandleActionRegistry({$slug}): {$class} needs exactly ['models' => ?list, 'permissions' => ?list]");
        }
        $models = $rule['models'];
        if ($models !== null) {
            $models = array_map(fn ($m) => self::cls($slug, $m), self::list($slug, $class, 'models', $models));
        }
        // null = the action enforces its own authorize() (the guard test requires it); an EMPTY list would mean nobody
        // but platform admins, which is never what a feature meant, so it is refused instead of guessed.
        $permissions = $rule['permissions'];
        if ($permissions !== null) {
            $permissions = self::list($slug, $class, 'permissions', $permissions);
        }

        return ['models' => $models, 'permissions' => $permissions];
    }

    /** @return list<string> */
    private static function names(string $slug, string $class, mixed $names): array
    {
        return self::list($slug, $class, 'permission names', $names);
    }

    private static function deleteOwner(string $slug, string $model, mixed $owner): string|array
    {
        if (is_string($owner) && $owner !== '') {
            return $owner;
        }
        if (is_array($owner) && $owner !== []) {
            foreach ($owner as $permissionName => $filter) {
                if (! is_string($permissionName) || $permissionName === '' || ! is_array($filter)) {
                    throw new InvalidArgumentException("HandleActionRegistry({$slug}): {$model} delete owner must be 'permission_name' or [permission_name => column filter]");
                }
            }

            return $owner;
        }
        throw new InvalidArgumentException("HandleActionRegistry({$slug}): {$model} has no delete owner");
    }

    /** @return list<string> */
    private static function list(string $slug, string $class, string $what, mixed $value): array
    {
        if (! is_array($value) || $value === [] || array_keys($value) !== range(0, count($value) - 1)) {
            throw new InvalidArgumentException("HandleActionRegistry({$slug}): {$class} {$what} must be a non-empty list");
        }
        foreach ($value as $v) {
            if (! is_string($v) || $v === '') {
                throw new InvalidArgumentException("HandleActionRegistry({$slug}): {$class} {$what} holds a non-string");
            }
        }

        return $value;
    }
}
