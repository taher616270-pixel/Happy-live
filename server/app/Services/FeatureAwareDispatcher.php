<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\FeatureSwitch;
use Illuminate\Events\Dispatcher;

/**
 * The event dispatcher: a listener that belongs to a feature (a class of Modules\<Module>\..., or a closure written in a module's file) is not
 * run while that feature is switched off (FeatureSwitch). The event itself still fires and the base's listeners and every other feature's still
 * run, so a closed feature is, for the rest of the system, as if its code were not there. The module stays installed.
 */
class FeatureAwareDispatcher extends Dispatcher
{
    /**
     * Events whose listeners run even when the feature that owns them is switched off: a person's data is removed with the person
     * (data protection outranks the switch). A closed feature that was not asked here would keep that person's rows behind.
     */
    public const ALWAYS_RUN = [
        \App\Events\Users\UserDeleting::class,
        \App\Events\Admin\AdminUserDeleting::class,
    ];

    /** Binds `events` to this dispatcher (or the given subclass) as the framework builds its own: queue resolver, transaction manager. */
    public static function bindInto(\Illuminate\Foundation\Application $app, string $class = self::class): void
    {
        $app->singleton('events', fn ($app) => (new $class($app))
            // without the queue resolver a queued listener (the ban push) cannot be queued
            ->setQueueResolver(fn () => $app->make(\Illuminate\Contracts\Queue\Factory::class))
            ->setTransactionManagerResolver(fn () => $app->bound('db.transactions') ? $app->make('db.transactions') : null));
    }

    public function makeListener($listener, $wildcard = false)
    {
        $made = parent::makeListener($listener, $wildcard);
        $class = $this->listenerClass($listener);
        $inModule = $listener instanceof \Closure && $this->closureInModule($listener);

        if ($class === null && ! $inModule) {
            return $made;
        }

        return function ($event, $payload) use ($made, $class, $listener, $inModule) {
            if (! in_array($event, self::ALWAYS_RUN, true) && ! ($class !== null && is_a($class, \App\Contracts\RunsEvenWhenFeatureIsOff::class, true)) && ($class !== null ? FeatureSwitch::classOff($class) : ($inModule && $this->closureOff($listener)))) {
                return null;
            }

            return $made($event, $payload);
        };
    }

    private function listenerClass(mixed $listener): ?string
    {
        $class = is_string($listener) ? explode('@', $listener)[0] : (is_array($listener) && is_string($listener[0] ?? null) ? $listener[0] : null);

        $class = $class === null ? null : ltrim($class, '\\');

        return $class !== null && FeatureSwitch::ownerOfClass($class) !== null ? $class : null;
    }

    private function closureInModule(\Closure $listener): bool
    {
        return FeatureSwitch::ownerOfFile((string) (new \ReflectionFunction($listener))->getFileName()) !== null;
    }

    private function closureOff(\Closure $listener): bool
    {
        $owner = FeatureSwitch::ownerOfFile((string) (new \ReflectionFunction($listener))->getFileName());

        return $owner !== null && ! FeatureSwitch::isOn($owner);
    }
}
