<?php

declare(strict_types=1);

namespace App\Support;

use App\Features\FeatureRegistry;
use App\Services\AppFeatureService;
use Closure;

/**
 * THE one answer to "is this feature switched on": app_features.status of its switch (feature.json app_switch, else the slug), and of
 * its parent's (an add-on is off while its parent is). The answer is AppFeatureService::isEnable, so it is cached and the cache is
 * dropped when the switch is saved (AppFeature model hooks); there is no second store.
 *
 * A switched-off feature behaves as if its code were not there, for everyone: its panel places (PanelSlots, grid columns, tabs, row
 * actions, cards, sections), its answers in the API (UserPayload, VersionPayload, identity ways), its FeatureCalls (the caller's
 * default answers), its routes (404, except a method marked AnswersWhenFeatureIsOff), its listeners and jobs (not run). The module stays
 * installed and its data stays stored. Every registry asks `ownerOn($owner)` where it hands out what a feature registered; a feature carries none of this itself.
 *
 * An owner that is not a feature (the base, a test) is always on.
 */
final class FeatureSwitch
{
    /** @var array{features:array<string,array>,byModule:array<string,string>}|null */
    private static ?array $map = null;

    private static ?Closure $manifests = null;

    /** how long a process keeps an answer: a list draws hundreds of entries and each asks (a switch saved in this process drops it at once) */
    private const MEMO_SECONDS = 2;

    /** @var array<string,array{0:int,1:bool}> */
    private static array $memo = [];

    public static function isOn(string $slug): bool
    {
        $hit = self::$memo[$slug] ?? null;
        if ($hit !== null && time() - $hit[0] < self::MEMO_SECONDS) {
            return $hit[1];
        }
        // Reading a switch is a query, and a query is an event: a listener written inside a module asks "is my feature on" (FeatureAwareDispatcher)
        // while the answer is still being read, which reads it again, without end (an 8 GB process). The nested question is answered open and not remembered.
        if (self::$reading) {
            return true;
        }
        self::$reading = true;
        try {
            $on = self::resolve($slug);
        } finally {
            self::$reading = false;
        }
        self::$memo[$slug] = [time(), $on];

        return $on;
    }

    private static bool $reading = false;

    /**
     * The answer to "is it on" read again now (the short memory is not used and the answer replaces it): true or false, or null when the
     * switch cannot be read (cache or database down). A caller that must not act on a failed read as if it were "off" (a queued job) asks this.
     */
    public static function freshState(string $slug): ?bool
    {
        unset(self::$memo[$slug]);
        try {
            $on = self::resolve($slug, true);
        } catch (\Throwable) {
            return null;
        }
        self::$memo[$slug] = [time(), $on];

        return $on;
    }

    private static function resolve(string $slug, bool $strict = false): bool
    {
        $seen = [];
        while ($slug !== '' && ! isset($seen[$slug])) {
            $seen[$slug] = true;
            $manifest = self::map()['features'][$slug] ?? null;
            $switch = is_string($manifest['app_switch'] ?? null) ? $manifest['app_switch'] : $slug;
            try {
                if (! AppFeatureService::readStatus($switch)) {
                    return false;
                }
            } catch (\Throwable $e) {
                if ($strict && $manifest !== null) {
                    throw $e;
                }
                // the switch cannot be read (cache or database down): a feature is closed, as the stricter answer to "is it on" when nobody
                // knows (it stays off until the store answers). A name that is no feature (the base, a test) has no switch to lose: open.
                return $manifest === null;
            }
            $slug = is_string($manifest['parent'] ?? null) ? $manifest['parent'] : '';
        }

        return true;
    }

    /** @return array<string,array> slug => manifest of every feature the registry knows (the seam of useManifests applies) */
    public static function manifests(): array
    {
        return self::map()['features'];
    }

    /** what a registry asks of an entry's owner */
    public static function ownerOn(string $owner): bool
    {
        return self::isOn($owner);
    }

    /** the feature whose module owns this class (Modules\<Module>\...), or null for a class of the base */
    public static function ownerOfClass(string $class): ?string
    {
        if (! str_starts_with($class, 'Modules\\')) {
            return null;
        }
        $module = explode('\\', $class)[1] ?? '';

        return self::map()['byModule'][$module] ?? null;
    }

    /** a class of a feature that is switched off (a class of the base or of an unknown module: false) */
    public static function classOff(string $class): bool
    {
        $owner = self::ownerOfClass($class);

        return $owner !== null && ! self::isOn($owner);
    }

    /** the feature that owns this route (its controller, or the file of its closure, lives in a module), or null */
    public static function ownerOfRoute(\Illuminate\Routing\Route $route): ?string
    {
        // declared in a module's file (FeatureAwareRouter): the feature of that module, whatever class answers it
        $declared = $route->getAction('feature_module');
        if (is_string($declared) && isset(self::map()['byModule'][$declared])) {
            return self::map()['byModule'][$declared];
        }

        $uses = $route->getAction('uses');
        if (is_string($uses)) {
            return self::ownerOfClass(ltrim(explode('@', $uses)[0], '\\'));
        }
        if ($uses instanceof Closure) {
            return self::ownerOfFile((string) (new \ReflectionFunction($uses))->getFileName());
        }

        return null;
    }

    /**
     * A route that answers while its feature is off: its controller METHOD carries #[AnswersWhenFeatureIsOff]. Nothing else opens it: not a mark
     * on another method of the controller, not an interface of the class. A closure cannot carry it. The route's middleware still runs.
     */
    public static function answersWhenOff(\Illuminate\Routing\Route $route): bool
    {
        $uses = $route->getAction('uses');
        if (! is_string($uses)) {
            return false;
        }
        [$class, $method] = array_pad(explode('@', $uses, 2), 2, '__invoke');

        return method_exists($class, $method)
            && (new \ReflectionMethod($class, $method))->getAttributes(\App\Contracts\AnswersWhenFeatureIsOff::class) !== [];
    }

    /** the feature that owns this artisan command (its class is a module's), or null: a command of the base, or a name nobody has */
    public static function ownerOfCommand(string $name): ?string
    {
        try {
            $command = app(\Illuminate\Contracts\Console\Kernel::class)->all()[$name] ?? null;
        } catch (\Throwable) {
            return null;
        }

        // a command that finishes what was started (a round to close, coins to give back) runs whatever the switch says: it has no owner to ask
        return $command === null || $command instanceof \App\Contracts\RunsEvenWhenFeatureIsOff ? null : self::ownerOfClass($command::class);
    }
    /** the feature whose module folder holds this file, or null */
    public static function ownerOfFile(string $file): ?string
    {
        $file = str_replace('\\', '/', $file);
        $modules = str_replace('\\', '/', base_path('Modules')) . '/';

        return str_starts_with($file, $modules)
            ? (self::map()['byModule'][explode('/', substr($file, strlen($modules)))[0]] ?? null)
            : null;
    }

    /** test seam: the manifests (slug => manifest with `module`) the answers are built from */
    public static function useManifests(?Closure $manifests): void
    {
        self::$manifests = $manifests;
        self::$map = null;
        self::$memo = [];
    }

    public static function flush(): void
    {
        self::$map = null;
        self::$memo = [];
    }

    /** @return array{features:array<string,array>,byModule:array<string,string>} */
    private static function map(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }
        try {
            $features = self::$manifests !== null ? (self::$manifests)() : FeatureRegistry::make()->all();
        } catch (\Throwable) {
            $features = [];
        }
        $byModule = [];
        foreach ($features as $slug => $m) {
            $module = $m['module'] ?? null;
            if (is_string($module) && $module !== '') {
                $byModule[$module] = (string) $slug;
            }
        }

        return self::$map = ['features' => $features, 'byModule' => $byModule];
    }
}
