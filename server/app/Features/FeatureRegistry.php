<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use JsonException;

/**
 * the feature registry.
 *
 * Reads every `Modules/<X>/feature.json` of the modules that `modules_statuses.json` enables, checks the
 * identity fields, resolves the dependency order and can freeze the result to `bootstrap/cache/features.php`
 * (`php artisan feature:cache`). One broken feature never takes the rest down: it lands in `failed()` with the
 * reason, and everything that needs it fails with it.
 *
 * The full slot schema and the static rules are `feature:validate`; this class only guarantees an identity
 * that is safe to depend on: contract, slug, kind, parent, version and the requires/optional/conflicts lists.
 */
final class FeatureRegistry
{
    public const SLUG_PATTERN = '/^[a-z][a-z0-9_]{1,30}$/D';

    private const CACHE_VERSION = 1;

    /** contract 4.4 item 1: names a feature may never take (the base owns them, or they are structural prefixes) */
    public const RESERVED_SLUGS = [
        'base', 'app', 'admin', 'api', 'auth', 'users', 'bans', 'reports', 'notifications', 'settings',
        'sdk', 'core', 'system', 'vendor', 'legacy', 'ext', 'test', 'null', 'public', 'storage', 'config',
        'cache', 'queue', 'platform',
        // artisan namespaces of the framework and the base: a preflight "<slug>:..." must never be able to name one
        'migrate', 'db', 'make', 'route', 'schedule', 'schema', 'session', 'octane', 'optimize', 'package', 'model', 'module', 'event', 'env', 'key', 'lang', 'view', 'stub', 'sanctum', 'rbac', 'audit', 'panel', 'media', 'data', 'log', 'feature', 'update', 'cleanup', 'aggregate', 'redis', 'tinker', 'serve', 'down', 'up',
    ];

    /** the registry shared while the application boots, and the application it was made for (see make()) */
    private static ?self $booting = null;

    private static ?object $bootingFor = null;

    /** @var array{features:array<string,array>,order:string[],failed:array<string,string>}|null */
    private ?array $state = null;

    /** @param string[] $disabled slugs switched off for this process only (FEATURES_DISABLED) */
    public function __construct(
        private readonly string $modulesPath,
        private readonly string $statusesFile,
        private readonly ?string $cacheFile = null,
        private readonly array $disabled = [],
        private readonly ?FirstPartyCatalogue $catalogue = null,
        private readonly ?BaseCapabilities $capabilities = null,
        /** true: a feature whose `requires` constraint is not met leaves out of the registry (failed()); false: report only (warnings()); null = config('features.enforce_requires_versions') */
        private readonly ?bool $enforceVersions = null,
    ) {
    }

    /**
     * A registry for what is on disk now. While the application boots, everything that asks for one - the activator that decides which modules start, then the
     * route and screen providers, the error catalogue, the translation and switch lookups - gets the same instance: an install without `feature:cache` scans the
     * folder of every enabled module for each instance (it reads and hashes every file of every first-party module), and a boot with a hundred modules on scanned
     * once per asker. The shared one is forgotten the moment the application is booted, so nothing after the boot ever sees a registry older than its own call.
     */
    public static function make(): self
    {
        $app = Container::getInstance();
        if (! $app instanceof Application || $app->isBooted()) {
            return self::fresh();
        }
        if (self::$bootingFor !== $app) {
            self::$booting = self::fresh();
            self::$bootingFor = $app;
            $app->booted(static function (): void {
                self::$booting = self::$bootingFor = null;
            });
        }

        return self::$booting;
    }

    private static function fresh(): self
    {
        $raw = $_SERVER['FEATURES_DISABLED'] ?? $_ENV['FEATURES_DISABLED'] ?? getenv('FEATURES_DISABLED');
        $disabled = is_string($raw) && $raw !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $raw))))
            : [];

        return new self(
            base_path('Modules'),
            // the file the module loader reads (config/modules.php, MODULES_STATUSES_FILE), not a fixed path: a scratch install
            // with its own switches must see its own features
            (string) (config('modules.activators.file.explicit') ?: base_path('modules_statuses.json')),
            base_path('bootstrap/cache/features.php'),
            $disabled,
        );
    }

    /** @return array<string,array> slug => manifest (+ `module`, the folder name) */
    public function all(): array
    {
        return $this->state()['features'];
    }

    /** @return string[] slugs, dependencies before dependents */
    public function order(): array
    {
        return $this->state()['order'];
    }

    /** @return array<string,string> module folder => reason */
    public function failed(): array
    {
        return $this->state()['failed'];
    }

    /** @return array<string,list<string>> slug => the sentences of the `requires` version constraints it does not meet (what the panel and appgo:watch-disk show; report only unless enforced) */
    public function warnings(): array
    {
        return $this->state()['warnings'] ?? [];
    }

    public function has(string $slug): bool
    {
        return isset($this->state()['features'][$slug]);
    }

    public function get(string $slug): ?array
    {
        return $this->state()['features'][$slug] ?? null;
    }

    /** @return string[] slugs of the add-ons whose parent is $slug */
    public function children(string $slug): array
    {
        $out = [];
        foreach ($this->state()['features'] as $s => $m) {
            if (($m['parent'] ?? null) === $slug) {
                $out[] = $s;
            }
        }

        return $out;
    }

    /** @return string[] slugs that cannot work without $slug (hard requires or parent) */
    public function dependents(string $slug): array
    {
        $out = [];
        foreach ($this->state()['features'] as $s => $m) {
            if (in_array($slug, $this->hardDependencies($m), true)) {
                $out[] = $s;
            }
        }

        return $out;
    }

    public function isCached(): bool
    {
        return $this->cacheFile !== null && is_file($this->cacheFile);
    }

    /** Re-reads the module folders (ignores the cache file) and keeps the answer for this process. */
    public function refresh(): self
    {
        \App\Support\Secrets\SecretInventory::clearCache();
        $this->state = $this->scan();

        return $this;
    }

    /** Writes `bootstrap/cache/features.php` from a fresh scan; returns the number of features frozen. */
    public function cache(): int
    {
        \App\Support\Secrets\SecretInventory::clearCache();
        if ($this->cacheFile === null) {
            throw new \LogicException('This registry has no cache file.');
        }
        // FEATURES_DISABLED is per process: the frozen file must never depend on the env of whoever ran the command.
        $state = ModuleHashMemo::withoutMemo(fn () => (new self($this->modulesPath, $this->statusesFile, null, [], $this->catalogue, $this->capabilities, $this->enforceVersions))->scan());
        $payload = [
            'version' => self::CACHE_VERSION,
            'features' => $state['features'],
            'order' => $state['order'],
            'failed' => $state['failed'],
            'warnings' => $state['warnings'],
            // the switch the answer was made with: a process whose switch is the other one does not read it (flipping the switch needs no feature:cache)
            'enforce_versions' => $this->enforcing(),
            // what the module switches were when this was frozen: a process that runs with other statuses (MODULES_STATUSES_FILE) does not read it
            'statuses_sha' => $this->statusesSha(),
            // the channel whose signatures let these modules in: a registry frozen on the dev channel must never be read by a release server
            'channel' => $this->channel(),
        ];
        $php = "<?php\n\nreturn " . var_export($payload, true) . ";\n";

        $dir = dirname($this->cacheFile);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException("Cannot create {$dir}");
        }
        $tmp = $this->cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, $php, LOCK_EX) === false) {
            throw new \RuntimeException("Cannot write {$tmp}");
        }
        if (! @rename($tmp, $this->cacheFile)) {
            @unlink($this->cacheFile);
            if (! rename($tmp, $this->cacheFile)) {
                @unlink($tmp);
                throw new \RuntimeException("Cannot replace {$this->cacheFile}");
            }
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->cacheFile, true);
        }
        $this->state = $this->disabled !== [] ? $this->withoutDisabled($state['features'], $state['failed']) : $state;

        return count($state['features']);
    }

    public function clear(): bool
    {
        \App\Support\Secrets\SecretInventory::clearCache();
        $this->state = null;
        if ($this->cacheFile === null || ! is_file($this->cacheFile)) {
            return false;
        }
        $ok = @unlink($this->cacheFile);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->cacheFile, true);
        }

        return $ok;
    }

    // ------------------------------------------------------------------ internals

    /** @return array{features:array<string,array>,order:string[],failed:array<string,string>} */
    private function state(): array
    {
        if ($this->state !== null) {
            return $this->state;
        }

        $cached = $this->readCache();

        return $this->state = $cached ?? $this->scan();
    }

    private static bool $warnedStaleCache = false;

    private static function warnStaleCacheOnce(): void
    {
        if (self::$warnedStaleCache) {
            return;
        }
        self::$warnedStaleCache = true;
        try {
            \Illuminate\Support\Facades\Log::warning('The frozen feature registry was made for other module statuses than the ones in force: every request scans all the feature folders until `php artisan feature:cache` is run.');
        } catch (\Throwable) {
            // the log is not ready this early: the scan still answers
        }
    }

    /** for tests: forget that the warning was already given in this process */
    public static function forgetStaleCacheWarning(): void
    {
        self::$warnedStaleCache = false;
    }

    private function readCache(): ?array
    {
        if ($this->cacheFile === null || ! is_file($this->cacheFile)) {
            return null;
        }
        try {
            $data = @include $this->cacheFile;
        } catch (\Throwable) {
            return null; // truncated or hand-edited file: fall back to a scan instead of a 500
        }
        if (! is_array($data) || ($data['version'] ?? null) !== self::CACHE_VERSION
            || ! is_array($data['features'] ?? null) || ! is_array($data['order'] ?? null) || ! is_array($data['failed'] ?? null)) {
            return null;
        }
        // frozen from other module switches than the ones in force: the folders are read again (a cache of before the hash is still trusted).
        // When the statuses file changes without `feature:cache` running after it, the cache never matches again and EVERY request of the process scans
        // every Modules/*/feature.json until `feature:cache` is run: that is what the warning (once per process) tells.
        if (isset($data['statuses_sha']) && $data['statuses_sha'] !== $this->statusesSha()) {
            self::warnStaleCacheOnce();

            return null;
        }
        // frozen with the other value of features.enforce_requires_versions (a cache of before it was made with false): the folders are read again
        if ((bool) ($data['enforce_versions'] ?? false) !== $this->enforcing()) {
            return null;
        }
        // frozen for another channel (a registry with no channel is a release one): the dev build of a module is let in by the dev channel only, so the folders are read again
        if (FeatureChannel::normalize(is_string($data['channel'] ?? null) ? $data['channel'] : null) !== $this->channel()) {
            self::warnStaleCacheOnce();

            return null;
        }
        // FEATURES_DISABLED is per process: it filters the frozen answer, it never rewrites the cache.
        if ($this->disabled !== []) {
            return $this->withoutDisabled($data['features'], $data['failed']);
        }

        return ['features' => $data['features'], 'order' => $data['order'], 'failed' => $data['failed'], 'warnings' => is_array($data['warnings'] ?? null) ? $data['warnings'] : []];
    }

    /** @return array{features:array<string,array>,order:string[],failed:array<string,string>} */
    private function scan(): array
    {
        $statuses = $this->readStatuses();
        $failed = [];
        $found = [];

        $dirs = is_dir($this->modulesPath) ? (scandir($this->modulesPath) ?: []) : [];
        sort($dirs, SORT_STRING);
        foreach ($dirs as $dir) {
            if ($dir === '.' || $dir === '..') {
                continue;
            }
            $file = $this->modulesPath . '/' . $dir . '/feature.json';
            if (! is_file($file)) {
                continue;
            }
            if (($statuses[$dir] ?? false) !== true) {
                continue; // installed but disabled: no code, nothing to register
            }
            $manifest = $this->parse($dir, $file, $failed);
            if ($manifest !== null) {
                // F2b at boot: a catalogue name only loads from the module that was signed for it
                $problem = ($this->catalogue ?? FirstPartyCatalogue::default())->problem($manifest['slug'], $this->modulesPath . '/' . $dir);
                if ($problem !== null) {
                    $failed[$dir] = $problem;
                    continue;
                }
                $found[$dir] = $manifest;
            }
        }

        return $this->withoutDisabled($found, $failed, true);
    }

    /**
     * Applies FEATURES_DISABLED, duplicate slugs, missing requirements and cycles, then orders.
     *
     * @param array<string,array> $manifests keyed by module folder (scan) or by slug (cache)
     * @return array{features:array<string,array>,order:string[],failed:array<string,string>}
     */
    private function withoutDisabled(array $manifests, array $failed, bool $fromScan = false): array
    {
        $bySlug = [];
        if ($fromScan) {
            $dups = [];
            foreach ($manifests as $dir => $m) {
                $dups[$m['slug']][] = $dir;
            }
            foreach ($dups as $slug => $dirs) {
                if (count($dirs) > 1) {
                    foreach ($dirs as $d) {
                        $failed[$d] = "duplicate slug '{$slug}' in " . implode(', ', $dirs);
                        unset($manifests[$d]);
                    }
                }
            }
            foreach ($manifests as $m) {
                $bySlug[$m['slug']] = $m;
            }
        } else {
            $bySlug = $manifests;
        }

        foreach ($this->disabled as $slug) {
            if (isset($bySlug[$slug])) {
                unset($bySlug[$slug]);
            }
        }

        // a feature that needs more of the base than this base offers (requires base:<component>@<level>) is out, with the sentence that says which
        // component and which level; the fixpoint below takes the features that need it
        $capabilities = $this->capabilities ?? new BaseCapabilities();
        foreach ($bySlug as $slug => $m) {
            if (($why = $capabilities->problem($m, (string) $slug)) !== null) {
                $failed[$m['module']] = $why;
                unset($bySlug[$slug]);
            }
        }

        // a `requires` with a version (gifts@^1.4) the feature on disk does not meet: the sentence goes to warnings() always; with the switch on the feature
        // is out as well (and what needs it, below). Never a throw: the app boots without it
        $warnings = [];
        $out = [];
        $versions = RequiresVersions::versionsOf($bySlug);
        $enforce = $this->enforcing();
        foreach ($bySlug as $slug => $m) {
            // a violation of the known list (the eight mall@^1 that exist already) is said and never takes the feature out, with the switch on as well: the same rule as the installer
            $sentences = [];
            $blocking = [];
            foreach (RequiresVersions::unmet((string) $slug, $m, $versions) as $u) {
                if (RequiresVersions::isKnown($u['feature'], $u['requires'])) {
                    $sentences[] = $u['sentence'] . RequiresVersions::KNOWN_NOTE;
                } else {
                    $sentences[] = $blocking[] = $u['sentence'];
                }
            }
            foreach (RequiresVersions::conflicting((string) $slug, $m, $versions) as $hit) {
                $sentences[] = $blocking[] = $hit['sentence'];
            }
            // an optional constraint that is not met is said, never a reason to take the feature out
            array_push($sentences, ...RequiresVersions::optionalUnmet((string) $slug, $m, $versions));
            if ($sentences === []) {
                continue;
            }
            $warnings[$slug] = $sentences;
            if ($enforce && $blocking !== []) {
                $failed[$m['module']] = implode(' ', $blocking);
                $out[] = $slug;
            }
        }
        foreach ($out as $slug) {
            unset($bySlug[$slug]);
        }

        // fixpoint: a feature whose hard dependency is missing/failed fails too
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($bySlug as $slug => $m) {
                foreach ($this->hardDependencies($m) as $dep) {
                    if (! isset($bySlug[$dep])) {
                        $why = isset($warnings[$dep]) ? ' (' . implode(' ', $warnings[$dep]) . ')' : '';
                        $failed[$m['module']] = "requires '{$dep}' which is not installed, enabled or valid" . $why;
                        $warnings[$slug] ??= ["{$slug} is out because it needs '{$dep}'" . $why];
                        unset($bySlug[$slug]);
                        $changed = true;
                        break;
                    }
                }
            }
        }

        [$order, $cyclic] = $this->topological($bySlug);
        foreach ($cyclic as $slug) {
            $failed[$bySlug[$slug]['module']] = 'dependency cycle: ' . implode(' -> ', $this->cyclePath($bySlug, $slug));
            unset($bySlug[$slug]);
        }
        if ($cyclic !== []) {
            // cycle members gone: dependents of them must go too, then reorder
            return $this->withoutDisabled($bySlug, $failed);
        }

        ksort($failed, SORT_STRING);

        return ['features' => $bySlug, 'order' => $order, 'failed' => $failed, 'warnings' => $warnings];
    }

    private function enforcing(): bool
    {
        return $this->enforceVersions ?? self::enforceFromConfig();
    }

    private static function enforceFromConfig(): bool
    {
        try {
            return (bool) config('features.enforce_requires_versions', false);
        } catch (\Throwable) {
            return false; // no application yet: report only
        }
    }

    /** @return string[] slugs this manifest cannot work without */
    private function hardDependencies(array $m): array
    {
        $deps = [];
        foreach ($m['requires'] ?? [] as $r) {
            if (! is_string($r) || str_starts_with($r, 'base:')) {
                continue; // base components are not features: BaseCapabilities compares their level
            }
            $deps[] = explode('@', $r, 2)[0];
        }
        if (($m['kind'] ?? 'feature') === 'addon' && is_string($m['parent'] ?? null)) {
            $deps[] = $m['parent'];
        }

        return array_values(array_unique($deps));
    }

    /**
     * Kahn's algorithm with a stable (alphabetical) tie-break.
     *
     * @param array<string,array> $bySlug
     * @return array{0:string[],1:string[]} [order, slugs left in a cycle]
     */
    private function topological(array $bySlug): array
    {
        $indeg = [];
        $out = [];
        foreach ($bySlug as $slug => $m) {
            $indeg[$slug] = 0;
        }
        foreach ($bySlug as $slug => $m) {
            foreach ($this->hardDependencies($m) as $dep) {
                $indeg[$slug]++;
                $out[$dep][] = $slug;
            }
        }
        $ready = array_keys(array_filter($indeg, fn ($n) => $n === 0));
        sort($ready, SORT_STRING);
        $order = [];
        while ($ready) {
            $s = array_shift($ready);
            $order[] = $s;
            foreach ($out[$s] ?? [] as $next) {
                if (--$indeg[$next] === 0) {
                    $ready[] = $next;
                    sort($ready, SORT_STRING);
                }
            }
        }

        return [$order, array_values(array_diff(array_keys($bySlug), $order))];
    }

    /** @return string[] a readable cycle through $start */
    private function cyclePath(array $bySlug, string $start): array
    {
        $path = [$start];
        $cur = $start;
        for ($i = 0; $i < count($bySlug); $i++) {
            $next = null;
            foreach ($this->hardDependencies($bySlug[$cur]) as $dep) {
                if (isset($bySlug[$dep])) {
                    $next = $dep;
                    if ($dep === $start || in_array($dep, $path, true)) {
                        $path[] = $dep;

                        return $path;
                    }
                    break;
                }
            }
            if ($next === null) {
                break;
            }
            $path[] = $next;
            $cur = $next;
        }

        return $path;
    }

    /** the module switches in force, as a hash that does not depend on the order of the file */
    private function channel(): string
    {
        return $this->catalogue?->channel() ?? FeatureChannel::current();
    }

    private function statusesSha(): string
    {
        $statuses = $this->readStatuses();
        ksort($statuses);

        return sha1((string) json_encode($statuses));
    }

    /** @return array<string,bool> */
    private function readStatuses(): array
    {
        if (! is_file($this->statusesFile)) {
            return [];
        }
        $d = json_decode((string) file_get_contents($this->statusesFile), true);

        return is_array($d) ? array_map(fn ($v) => $v === true, $d) : [];
    }

    /** @param array<string,string> $failed */
    private function parse(string $dir, string $file, array &$failed): ?array
    {
        try {
            $m = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $failed[$dir] = 'invalid feature.json: ' . $e->getMessage();

            return null;
        }
        if (! is_array($m) || array_is_list($m)) {
            $failed[$dir] = 'feature.json must be a JSON object';

            return null;
        }
        $err = $this->identityError($m);
        if ($err !== null) {
            $failed[$dir] = $err;

            return null;
        }
        foreach (['requires', 'optional', 'conflicts'] as $k) {
            $m[$k] = $m[$k] ?? [];
        }
        $m['module'] = $dir;
        $m['parent'] = $m['parent'] ?? null;

        return $m;
    }

    /** the name a panel shows for a feature: its translated name key, else its plain name, else its slug */
    public static function displayName(array $manifest, string $slug): string
    {
        $key = $manifest['name']['key'] ?? null;

        return is_string($key) && trans($key) !== $key ? (string) trans($key) : (is_string($manifest['name'] ?? null) ? $manifest['name'] : $slug);
    }

    /** The identity rules every consumer shares (registry and feature:validate): null when the identity is sound. */
    public static function identityProblem(array $m): ?string
    {
        return (new self('', ''))->identityError($m);
    }

    private function identityError(array $m): ?string
    {
        if (! isset($m['contract']) || ! is_string($m['contract']) || ! preg_match('/^\d+\.\d+$/D', $m['contract'])) {
            return "contract must be 'major.minor'";
        }
        $slug = $m['slug'] ?? null;
        if (! is_string($slug) || ! preg_match(self::SLUG_PATTERN, $slug) || str_contains($slug, '__')) {
            return 'slug must match ^[a-z][a-z0-9_]{1,30}$ and contain no double underscore';
        }
        if (in_array($slug, self::RESERVED_SLUGS, true)) {
            return "slug '{$slug}' is reserved";
        }
        $kind = $m['kind'] ?? null;
        if (! in_array($kind, ['feature', 'addon'], true)) {
            return "kind must be 'feature' or 'addon'";
        }
        $parent = $m['parent'] ?? null;
        if ($kind === 'addon' && (! is_string($parent) || ! preg_match(self::SLUG_PATTERN, $parent))) {
            return 'an addon needs a valid parent slug';
        }
        if ($kind === 'feature' && $parent !== null) {
            return 'a feature has no parent';
        }
        if (! isset($m['version']) || ! is_string($m['version']) || ! preg_match('/^\d+\.\d+\.\d+([-+][0-9A-Za-z.-]+)?$/D', $m['version'])) {
            return 'version must be semver';
        }
        foreach (['requires', 'optional', 'conflicts'] as $k) {
            if (isset($m[$k]) && (! is_array($m[$k]) || ! array_is_list($m[$k]) || array_filter($m[$k], fn ($v) => ! is_string($v) || $v === ''))) {
                return "{$k} must be a list of non-empty strings";
            }
        }

        // what the feature asks of the base (base:<component>@<level>) must be written so that it can be compared; the level is compared apart
        return BaseCapabilities::formProblem($m);
    }
}
