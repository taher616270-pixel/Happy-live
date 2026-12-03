<?php

namespace App\Support\Routing;

use InvalidArgumentException;

/**
 * The delete guards a feature puts on the panel's resource controllers: a middleware that runs before destroy() and
 * refuses to delete a row another feature still depends on.
 *
 * MainController attaches them in getMiddleware() - the one choke point every panel controller goes through, which a
 * trait-shadowed destroy() cannot skip - so the base never names a feature's middleware. The feature registers its own
 * guard from its provider:
 *
 *   ResourceDeleteGuards::register(MainController::class, ThingDeleteGuard::class);
 *
 * A guard applies to the registered controller class and every subclass of it. A class that does not exist is refused
 * at registration: a typo here would otherwise leave deletes silently unguarded.
 */
final class ResourceDeleteGuards
{
    /** @var array<class-string, array<class-string, true>> controller => [middleware => true] */
    private static array $guards = [];

    /**
     * @param class-string $controllerClass
     * @param class-string $middleware
     */
    public static function register(string $controllerClass, string $middleware): void
    {
        foreach ([$controllerClass, $middleware] as $class) {
            if (! class_exists($class)) {
                throw new InvalidArgumentException("ResourceDeleteGuards: {$class} does not exist");
            }
        }

        self::$guards[$controllerClass][$middleware] = true;
    }

    /**
     * @param class-string $controllerClass
     * @param class-string $middleware
     */
    public static function forget(string $controllerClass, string $middleware): void
    {
        unset(self::$guards[$controllerClass][$middleware]);
    }

    /** Empties the registry: for a test that ends, so the next one starts with what its own providers register. */
    public static function flush(): void
    {
        if (app()->environment('production')) {
            throw new \LogicException('The flush of ResourceDeleteGuards removes the delete guards: it is for tests only and refuses to run in production');
        }
        self::$guards = [];
    }

    /** @return list<class-string> the guards for this controller, in registration order, each once */
    public static function for(object $controller): array
    {
        $middleware = [];
        foreach (self::$guards as $controllerClass => $guards) {
            if ($controller instanceof $controllerClass) {
                foreach (array_keys($guards) as $guard) {
                    $middleware[$guard] = true;
                }
            }
        }

        return array_keys($middleware);
    }
}
