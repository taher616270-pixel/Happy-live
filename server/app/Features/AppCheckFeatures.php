<?php

declare(strict_types=1);

namespace App\Features;

use App\Support\FailureForLog;
use App\Support\SchemaProbe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * N4 (App Go): the two keys app-check adds to its frozen payload (_contracts/backend/app-check-contract.md).
 *
 *  - `features`  public, every caller: {slug: {enabled: bool, min_app_version: int|null}}. The rows of app_features
 *    (the panel's switches) plus every feature of the frozen registry. A slug the app does not find stays open
 *    (AppFeatures on the app side), so an unknown or missing row never closes anything.
 *  - `manifest`  signed-in callers only (versions are not shown to strangers): the app slots of every open
 *    feature, filtered by the caller's build, behind an etag. The app sends back `manifest_etag`; an unchanged
 *    manifest answers {etag, manifest_unchanged: true} without the body.
 *
 * min_app_version is the app BUILD number (the `version` app-check already receives), an integer on the wire: that is
 * what the app parses (app_features.dart). Anything else declares no minimum.
 *
 * The registry is read only from bootstrap/cache/features.php (feature:cache): app-check is the hottest public
 * endpoint and must never scan the module folders per request.
 */
final class AppCheckFeatures
{
    /** the slots the app draws */
    public const APP_SLOTS = [
        'bottom_nav', 'home_sections', 'home_tabs', 'home_floating', 'discover_tabs', 'search_sources', 'profile_tabs',
        'profile_shortcuts', 'settings_entries', 'realtime_events', 'screens',
    ];

    /** @var array<string,bool>|null slug => open, null when the switches could not be read */
    private ?array $switches = null;

    private bool $switchesRead = false;

    /** @param \Closure():array<string,mixed> $switchRows slug => status of app_features */
    public function __construct(
        private readonly ?FeatureRegistry $registry,
        private readonly \Closure $switchRows,
    ) {
    }

    public static function make(): self
    {
        $registry = FeatureRegistry::make();

        return new self(
            $registry->isCached() ? $registry : null,
            static fn (): array => SchemaProbe::hasTable('app_features')
                ? DB::table('app_features')->pluck('status', 'slug')->all()
                : [],
        );
    }

    /**
     * The keys app-check appends. `manifest` only for a signed-in caller.
     *
     * @return array{features:array|object,manifest?:array}
     */
    public function payload(bool $signedIn, mixed $build, mixed $clientEtag): array
    {
        $out = ['features' => $this->features() ?: new \stdClass()];
        if ($signedIn) {
            $out['manifest'] = $this->manifest(self::buildNumber($build), is_string($clientEtag) ? $clientEtag : null);
        }

        return $out;
    }

    /** @return array<string,array{enabled:bool,min_app_version:int|null}> */
    public function features(): array
    {
        $switches = $this->switches();
        $out = [];

        foreach ($switches ?? [] as $slug => $open) {
            $out[(string) $slug] = ['enabled' => $open, 'min_app_version' => null];
        }

        foreach ($this->registered() as $slug => $m) {
            $out[$slug] = ['enabled' => $this->isOpen($m), 'min_app_version' => self::buildNumber($m['app']['min_app_version'] ?? null)];
        }

        foreach ($this->tabs() as $slug => $open) {
            $out[$slug] = ['enabled' => $open, 'min_app_version' => null];
        }

        ksort($out, SORT_STRING);

        return $out;
    }

    /**
     * The home tabs, composed at answer time from what the installed features opened (HomeTabs), not read from rows: a full build answers
     * every tab open with nothing to seed, a base alone answers none (no row = closed, on the app side). DEPLOY ORDER: the app that hides
     * a tab without its row needs this server first (or at the same time) on every deployment, or its tabs vanish.
     *
     * @return array<string,true>
     */
    public function tabs(): array
    {
        return \App\Support\HomeTabs::answer();
    }

    /** @return array{etag:string,manifest_unchanged:bool,features?:array} */
    public function manifest(?int $build, ?string $clientEtag): array
    {
        $features = [];
        $components = ComponentComposer::default()->compose($this->registered())['by_feature'];
        foreach ($this->registered() as $slug => $m) {
            if (! $this->isOpen($m) || ! self::reaches(self::buildNumber($m['app']['min_app_version'] ?? null), $build)) {
                continue;
            }
            $slots = [];
            foreach (self::APP_SLOTS as $name) {
                $entries = $m['slots'][$name] ?? null;
                if (! is_array($entries) || $entries === []) {
                    continue;
                }
                $kept = array_values(array_filter(
                    $entries,
                    fn ($e) => ! is_array($e) || self::reaches(self::buildNumber($e['min_app_version'] ?? null), $build),
                ));
                if ($kept !== []) {
                    $slots[$name] = $kept;
                }
            }
            $features[$slug] = [
                'version' => $m['version'],
                'contract' => $m['contract'],
                'kind' => $m['kind'],
                'parent' => $m['parent'] ?? null,
                'app_switch' => self::switchOf($m),
                // C1: the shared components the app build must carry for this feature (transitive, dependencies first)
                'components' => $components[$slug] ?? [],
                'slots' => $slots ?: new \stdClass(),
            ];
        }

        $etag = sha1(json_encode($features, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if ($clientEtag !== null && hash_equals($etag, $clientEtag)) {
            return ['etag' => $etag, 'manifest_unchanged' => true];
        }

        return ['etag' => $etag, 'manifest_unchanged' => false, 'features' => $features ?: new \stdClass()];
    }

    /** an int build, or a string of digits; anything else (semver, junk, <= 0) is "no minimum" / "unknown build" */
    public static function buildNumber(mixed $v): ?int
    {
        if (is_int($v)) {
            return $v > 0 ? $v : null;
        }
        if (is_string($v) && preg_match('/^[0-9]{1,9}$/D', $v)) {
            $n = (int) $v;

            return $n > 0 ? $n : null;
        }

        return null;
    }

    /**
     * feature:validate rule: every min_app_version (the `app` block and each app-slot entry) is a positive int build
     * number. Contract v2.1 wrote semver ("1.0.0"); the app compares build numbers, so semver is refused.
     *
     * @return list<array{code:string,path:string,message:string}>
     */
    public static function minAppVersionProblems(array $m): array
    {
        $out = [];
        $check = static function (array $holder, string $path) use (&$out): void {
            if (array_key_exists('min_app_version', $holder) && ! (is_int($holder['min_app_version']) && $holder['min_app_version'] > 0)) {
                $out[] = [
                    'code' => 'min_app_version_not_build',
                    'path' => $path,
                    'message' => 'min_app_version must be the app build number (a positive integer, e.g. 41), not semver or text',
                ];
            }
        };
        if (isset($m['app']) && is_array($m['app'])) {
            $check($m['app'], 'app.min_app_version');
        }
        foreach (self::APP_SLOTS as $name) {
            $entries = $m['slots'][$name] ?? null;
            if (! is_array($entries)) {
                continue;
            }
            foreach ($entries as $i => $entry) {
                if (is_array($entry)) {
                    $check($entry, "slots.{$name}.{$i}.min_app_version");
                }
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ internals

    /** @return array<string,array> slug => manifest, dependency order */
    private function registered(): array
    {
        if ($this->registry === null) {
            return [];
        }
        $all = $this->registry->all();
        $out = [];
        foreach ($this->registry->order() as $slug) {
            if (isset($all[$slug])) {
                $out[$slug] = $all[$slug];
            }
        }

        return $out;
    }

    /** no row = open; an unreadable switch table closes the registry's features (fail-closed) */
    private function isOpen(array $m): bool
    {
        $switches = $this->switches();
        if ($switches === null) {
            return false;
        }

        return $switches[self::switchOf($m)] ?? true;
    }

    private static function switchOf(array $m): string
    {
        return is_string($m['app_switch'] ?? null) ? $m['app_switch'] : $m['slug'];
    }

    private static function reaches(?int $min, ?int $build): bool
    {
        return $min === null || $build === null || $build >= $min;
    }

    /** @return array<string,bool>|null */
    private function switches(): ?array
    {
        if ($this->switchesRead) {
            return $this->switches;
        }
        $this->switchesRead = true;
        try {
            $rows = ($this->switchRows)();
            $this->switches = [];
            foreach ($rows as $slug => $status) {
                $this->switches[(string) $slug] = (int) $status !== 0;
            }
        } catch (\Throwable $e) {
            Log::error('app-check: app_features unreadable, registry features reported closed', FailureForLog::of($e));
            $this->switches = null;
        }

        return $this->switches;
    }
}
