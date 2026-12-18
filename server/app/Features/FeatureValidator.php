<?php

declare(strict_types=1);

namespace App\Features;

/**
 * static rules for one `feature.json`. Nothing is executed or booted: it reads
 * the manifest and the module folder only.
 *
 * Every violation is `[code, path, message]` so the command can print it and the tests can pin the code.
 */
final class FeatureValidator
{
    /** top-level keys a manifest may carry */
    public const TOP_LEVEL = [
        'contract', 'slug', 'kind', 'parent', 'version', 'name', 'description', 'icon', 'app_switch', 'legacy_switches',
        'requires', 'optional', 'conflicts', 'requires_services', 'capabilities', 'app', 'slots', 'remove',
        'account_settlers', // the kinds of account whose balances this feature settles when the account is deleted: user, agency, bd (AccountForfeiters)
        'provides', // the panels and positions a first-party feature brings (FeaturePortals)
        'manifest_slots', // the extra `slots.<name>` keys this feature owns: {"name": {"shape": "list"|"object"}}; the features that require it may use them before its provider has registered them
        'bundles', // the hidden features whose code ships inside this feature's package (the market sells this one only): each is also in `requires`; see docs/FEATURE-CONTRACT.md
        'namespace', // explicit exception: a grandfathered module whose PHP namespace is not Modules\<Studly(slug)>
    ];

    /** the official slots of the base; a feature adds a slot of its own with ManifestSlots::register */
    public const SLOTS = [
        'bottom_nav', 'home_sections', 'home_tabs', 'home_floating', 'discover_tabs', 'search_sources', 'profile_tabs',
        'profile_shortcuts', 'settings_entries', 'realtime_events', 'screens',
        'panel_menu', 'panel_screens', 'panel_permissions', 'panel_settings', 'panel_profile_tabs', 'handle_actions',
        'ban_types', 'notification_types',
        'routes', 'data', 'events', 'schedules', 'translations',
        'queues', 'components', 'translatable', 'errors', 'panel_assets', 'theme_looks', 'hooks', 'app_icons',
    ];

    /** slots whose value is an object, not a list */
    private const MAX_MANIFEST_BYTES = 262144;

    private const OBJECT_SLOTS = ['routes', 'data', 'events', 'translations', 'panel_assets', 'hooks'];

    public function __construct(private readonly ?string $modulePath = null, private readonly ?FirstPartyCatalogue $catalogue = null, private readonly bool $contract = true, private readonly bool $atInstall = false, /** @var array<string,string> slot name => shape, declared in the feature.json of the features this one requires (FeatureInstaller) */ private readonly array $declaredSlots = [])
    {
    }

    /**
     * What a feature.json declares under manifest_slots, as name => shape; the malformed entries are left out (the declaring feature's own
     * validation reports them). A name the base already owns is never returned: a feature cannot redefine an official slot.
     *
     * @return array<string,string>
     */
    public static function declaredSlots(array $m): array
    {
        $out = [];
        foreach (is_array($m['manifest_slots'] ?? null) ? $m['manifest_slots'] : [] as $name => $spec) {
            if (is_string($name) && preg_match('/^[a-z][a-z0-9_]*$/D', $name) && ! in_array($name, self::SLOTS, true) && is_array($spec) && array_keys($spec) === ['shape'] && in_array($spec['shape'], ['list', 'object'], true)) {
                $out[$name] = $spec['shape'];
            }
        }

        return $out;
    }

    /** @return list<array{code:string,path:string,message:string}> */
    private function manifestSlotsProblems(mixed $value): array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            return [$this->v('bad_manifest_slots', 'manifest_slots', 'manifest_slots must be an object: {"<slot>": {"shape": "list"|"object"}}')];
        }
        $v = [];
        foreach ($value as $name => $spec) {
            $path = "manifest_slots.{$name}";
            if (! is_string($name) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $name)) {
                $v[] = $this->v('bad_manifest_slots', $path, 'a slot name is lowercase letters, digits and _');
            } elseif (in_array($name, self::SLOTS, true)) {
                $v[] = $this->v('bad_manifest_slots', $path, "'{$name}' is an official slot of the base: a feature cannot declare it");
            } elseif (! is_array($spec) || ! in_array($spec['shape'] ?? null, ['list', 'object'], true) || array_diff(array_keys($spec), ['shape']) !== []) {
                $v[] = $this->v('bad_manifest_slots', $path, 'a declared slot is {"shape": "list"} or {"shape": "object"}');
            }
        }

        return $v;
    }

    /** @return list<array{code:string,path:string,message:string}> */
    public function validate(array $m): array
    {
        $v = [];
        $slug = is_string($m['slug'] ?? null) ? $m['slug'] : '';

        $problem = FeatureRegistry::identityProblem($m);
        if ($problem !== null) {
            $v[] = $this->v('identity', '', $problem);
        }
        foreach (array_keys($m) as $k) {
            if (! in_array($k, self::TOP_LEVEL, true)) {
                $v[] = $this->v('unknown_key', $k, "unknown top-level key '{$k}'");
            }
        }
        foreach (['name', 'description'] as $k) {
            if (isset($m[$k])) {
                $key = is_array($m[$k]) ? ($m[$k]['key'] ?? null) : null;
                if (! is_string($key) || ! $this->namespaced($key, $slug)) {
                    $v[] = $this->v('text_not_a_key', $k, "{$k} must be {\"key\": \"{$slug}::...\"}, never free text");
                }
            }
        }
        if (isset($m['legacy_switches']) && (! is_array($m['legacy_switches']) || array_filter($m['legacy_switches'], static fn ($s) => ! is_string($s) || ! preg_match('/^[a-z][a-z0-9_.]*$/D', $s)) !== [])) {
            $v[] = $this->v('bad_legacy_switches', 'legacy_switches', 'legacy_switches must be a list of lowercase switch keys');
        }
        if (isset($m['app_switch']) && (! is_string($m['app_switch']) || ! preg_match('/^[a-z][a-z0-9_.]*$/D', $m['app_switch']))) {
            $v[] = $this->v('bad_app_switch', 'app_switch', 'app_switch must be a lowercase key');
        } elseif (isset($m['app_switch']) && $m['app_switch'] !== $slug && ! str_starts_with($m['app_switch'], $slug . '.')) {
            $v[] = $this->v('app_switch_not_own', 'app_switch', "app_switch must be the feature's own slug or start with '{$slug}.': an underscore suffix could still be another feature's (or the base's) switch");
        }
        if (array_key_exists('namespace', $m) && (! is_string($m['namespace']) || ! preg_match('/^Modules\\\\[A-Za-z][A-Za-z0-9_]*(\\\\[A-Za-z][A-Za-z0-9_]*)*$/D', $m['namespace']))) {
            $v[] = $this->v('namespace_outside_modules', 'namespace', 'namespace must be a PHP namespace inside Modules\ (a core or vendor namespace would let a manifest point at code it does not own)');
        }
        if (isset($m['capabilities']) && (! is_array($m['capabilities']) || array_filter($m['capabilities'], fn ($c) => ! is_string($c) || trim($c) === ''))) {
            $v[] = $this->v('bad_capabilities', 'capabilities', 'capabilities must be a list of strings');
        }
        if (array_key_exists('requires_services', $m)) {
            $v = array_merge($v, $this->servicesProblems($m['requires_services']));
        }
        if (isset($m['icon']) && (! is_string($m['icon']) || ! preg_match('/^[a-z][a-z0-9_-]{1,40}$/D', $m['icon']))) {
            $v[] = $this->v('bad_icon', 'icon', 'icon must be the name of a catalogue icon (lowercase letters, digits, - and _), never a path or a URL');
        }
        if (array_key_exists('manifest_slots', $m)) {
            $v = array_merge($v, $this->manifestSlotsProblems($m['manifest_slots']));
        }
        $v = array_merge($v, AppCheckFeatures::minAppVersionProblems($m));
        $v = array_merge($v, ComponentComposer::shapeProblems($m));
        $v = array_merge($v, $this->dependencyRules($m, $slug));
        if (array_key_exists('bundles', $m)) {
            $v = array_merge($v, $this->bundlesProblems($m, $slug));
        }
        if (array_key_exists('account_settlers', $m) && (! is_array($m['account_settlers']) || ! array_is_list($m['account_settlers']) || $m['account_settlers'] === [] || array_diff($m['account_settlers'], \App\Support\Account\AccountForfeiters::SUBJECTS) !== [])) {
            $v[] = $this->v('bad_account_settlers', 'account_settlers', 'account_settlers must be a non-empty list of: ' . implode(', ', \App\Support\Account\AccountForfeiters::SUBJECTS));
        }
        // the tables are how the base knows the feature is installed here: a declaration without them could never refuse anything
        if (array_key_exists('account_settlers', $m) && array_filter((array) ($m['slots']['data']['tables'] ?? []), 'is_string') === []) {
            $v[] = $this->v('account_settlers_need_tables', 'slots.data.tables', 'a feature that declares account_settlers must list its tables in slots.data.tables');
        }
        foreach ((new FeaturePortals())->problems($m['provides'] ?? null, $slug) as $problem) {
            $v[] = $this->v('bad_provides', 'provides', $problem);
        }
        if (array_key_exists('remove', $m)) {
            $v = array_merge($v, RemoveSpec::problems($m['remove'], $slug));
        }

        $slots = $m['slots'] ?? [];
        if (! is_array($slots)) {
            return array_merge($v, [$this->v('slots_not_object', 'slots', 'slots must be an object')]);
        }
        foreach ($slots as $name => $value) {
            if (! in_array($name, self::SLOTS, true) && ! ManifestSlots::has((string) $name) && ! isset($this->declaredSlots[(string) $name]) && ! isset(self::declaredSlots($m)[(string) $name])) {
                $v[] = $this->v('unknown_slot', "slots.{$name}", $this->unknownSlotMessage((string) $name, $m, $slug));
                continue;
            }
            $isObject = in_array($name, self::OBJECT_SLOTS, true) || (ManifestSlots::has((string) $name) ? ManifestSlots::isObject((string) $name) : ($this->declaredSlots[(string) $name] ?? self::declaredSlots($m)[(string) $name] ?? 'list') === 'object');
            if ($isObject && (! is_array($value) || ($value !== [] && array_is_list($value)))) {
                $v[] = $this->v('slot_shape', "slots.{$name}", "{$name} must be an object");
                continue;
            }
            if (! $isObject && (! is_array($value) || ($value !== [] && ! array_is_list($value)))) {
                $v[] = $this->v('slot_shape', "slots.{$name}", "{$name} must be a list");
                continue;
            }
            if (! $isObject) {
                $v = array_merge($v, $this->listRules($name, $value, $slug));
            }
            if (ManifestSlots::has($name)) {
                $v = array_merge($v, ManifestSlots::problems($name, $value, $m));
            }
        }
        $v = array_merge($v, $this->keyRules($slots, $slug));
        $v = array_merge($v, $this->panelRules($slots, $slug, $m));
        $v = array_merge($v, $this->dataRules($slots['data'] ?? [], $slug));
        $v = array_merge($v, $this->routeRules($slots['routes'] ?? []));
        if (array_key_exists('translatable', $slots)) {
            $v = array_merge($v, TranslatableSpec::problems($slots['translatable'], $m, $this->modulePath));
        }
        if (array_key_exists('panel_assets', $slots)) {
            $v = array_merge($v, PanelAssetsSpec::problems($slots['panel_assets']));
        }
        if (array_key_exists('app_icons', $slots)) {
            $v = array_merge($v, AppIconsSpec::problems($slots['app_icons'], $slug, $this->modulePath));
        }
        if (array_key_exists('errors', $slots)) {
            $v = array_merge($v, ErrorsSpec::problems($slots['errors'], $slug));
        }
        if (array_key_exists('hooks', $slots)) {
            $v = array_merge($v, HooksSpec::problems($slots['hooks'], $slug, $this->modulePath, ArtisanNamespaces::moduleNamespace($m, basename((string) $this->modulePath))));
        }
        $tr = $slots['translations']['path'] ?? null;
        if ($tr !== null && (! is_string($tr) || trim($tr) === '' || str_contains($tr, '..') || str_starts_with($tr, '/') || str_starts_with($tr, '\\') || preg_match('/^[A-Za-z]:/', $tr))) {
            $v[] = $this->v('translations_path', 'slots.translations.path', 'translations.path must be a relative path inside the module');
        }
        if ($this->modulePath !== null) {
            $v = array_merge($v, $this->folderRules($m, $slug));
            $v = array_merge($v, $this->fileNameProblems());
            // the feature contract (docs/FEATURE-CONTRACT.md): a REQUIRED item that is missing refuses the feature, from day one
            if ($this->contract && is_file($this->modulePath . '/feature.json')) {
                $v = array_merge($v, $this->contractViolations());
            }
        }

        return $v;
    }

    /**
     * A shipped file's name is ASCII. The package travels as a ZIP, and a ZIP made without the UTF-8 flag (or opened without the matching switch) writes a
     * non-ASCII name as other bytes: the folder then hashes differently, the module reads as changed after signing, and the installer drops the exemptions
     * of a signed release. (12-02: eleven Arabic image names in Games made a clean install of UTD Games refuse 31 migrations.)
     */
    private function fileNameProblems(): array
    {
        $v = [];
        $root = rtrim(str_replace('\\', '/', (string) realpath((string) $this->modulePath)), '/');
        if ($root === '' || ! is_dir($root)) {
            return $v;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen($root) + 1);
            if (! $f->isFile() || preg_match('#^(vendor|node_modules)/#', $rel) === 1 || preg_match(FirstPartyCatalogue::NOT_SHIPPED, $rel) === 1) {
                continue;
            }
            if (preg_match('/[^ -~]/', $rel) === 1) {
                $v[] = $this->v('non_ascii_file_name', $rel, 'a file name must be ASCII (a ZIP without the UTF-8 flag changes the name, so the signed hash no longer matches): rename ' . bin2hex($rel) . ' (hex of the name)');
            }
        }

        return $v;
    }

    /** @return list<array{code:string,path:string,message:string}> */
    private function contractViolations(): array
    {
        try {
            $base = function_exists('base_path') ? base_path() : null;
        } catch (\Throwable) {
            $base = null;
        }

        return (new FeatureContract(dirname((string) $this->modulePath), $base))->violations(basename((string) $this->modulePath), $this->atInstall);
    }

    /**
     * requires_services: the outside services the feature cannot work fully without (App\Support\ExternalServices). A list of known keys, each once.
     *
     * @return list<array{code:string,path:string,message:string}>
     */
    private function servicesProblems(mixed $value): array
    {
        if (! is_array($value) || ($value !== [] && ! array_is_list($value))) {
            return [$this->v('bad_requires_services', 'requires_services', 'requires_services must be a list of service keys, for example ["pusher"]')];
        }
        $v = [];
        $seen = [];
        foreach ($value as $i => $key) {
            if (! is_string($key) || ! \App\Support\ExternalServices::exists($key)) {
                $v[] = $this->v('bad_requires_services', "requires_services.{$i}", 'requires_services may only name a service the base knows (' . implode(', ', \App\Support\ExternalServices::keys()) . ')');
            } elseif (isset($seen[$key])) {
                $v[] = $this->v('bad_requires_services', "requires_services.{$i}", "service '{$key}' is listed twice");
            }
            $seen[(string) (is_string($key) ? $key : '')] = true;
        }

        return $v;
    }

    private function dependencyRules(array $m, string $slug): array
    {
        $v = [];
        $sets = [];
        foreach (['requires', 'optional', 'conflicts'] as $k) {
            $raw = $m[$k] ?? [];
            // a non-list or non-string entry is an identity violation already reported; never feed it to explode()
            $sets[$k] = is_array($raw) ? array_map(fn ($x) => explode('@', is_string($x) ? $x : '', 2)[0], array_values($raw)) : [];
        }
        foreach (['requires', 'optional', 'conflicts'] as $k) {
            foreach (is_array($m[$k] ?? null) ? array_values($m[$k]) : [] as $i => $entry) {
                if (! is_string($entry) || str_starts_with($entry, 'base:')) {
                    continue;
                }
                [, $constraint] = RequiresVersions::split($entry);
                if ($constraint !== null && ($why = RequiresVersions::constraintProblem($constraint)) !== null) {
                    $v[] = $this->v('bad_requires_version', "{$k}.{$i}", "'{$entry}' has a version constraint that cannot be read (write it like gifts@^1.4, ~1.4 or >=1.4 <2): {$why}");
                }
            }
        }
        foreach ($sets as $k => $list) {
            if (in_array($slug, $list, true)) {
                $v[] = $this->v('self_reference', $k, "{$k} lists the feature itself");
            }
        }
        foreach (array_intersect($sets['requires'], $sets['optional']) as $x) {
            $v[] = $this->v('requires_and_optional', 'optional', "'{$x}' is both required and optional");
        }
        foreach (array_intersect(array_merge($sets['requires'], $sets['optional']), $sets['conflicts']) as $x) {
            $v[] = $this->v('requires_and_conflicts', 'conflicts', "'{$x}' is both a dependency and a conflict");
        }

        return $v;
    }

    /**
     * bundles: the slugs of features whose code travels inside this feature's package. The package is what the market sells, so a feature
     * the market does not list can only reach a buyer this way. Each one must be required too (the installer then plans it before this feature).
     */
    private function bundlesProblems(array $m, string $slug): array
    {
        $raw = $m['bundles'];
        if (! is_array($raw) || ! array_is_list($raw) || $raw === [] || array_filter($raw, static fn ($b) => ! is_string($b) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $b)) !== []) {
            return [$this->v('bad_bundles', 'bundles', 'bundles must be a non-empty list of feature slugs, for example ["games"]')];
        }
        $v = [];
        $required = array_map(static fn ($x): string => explode('@', is_string($x) ? $x : '', 2)[0], is_array($m['requires'] ?? null) ? array_values($m['requires']) : []);
        foreach (array_count_values($raw) as $b => $n) {
            if ($n > 1) {
                $v[] = $this->v('bad_bundles', 'bundles', "'{$b}' is bundled twice");
            }
        }
        foreach (array_unique($raw) as $b) {
            if ($b === $slug) {
                $v[] = $this->v('bad_bundles', 'bundles', 'a feature cannot bundle itself');
            } elseif (! in_array($b, $required, true)) {
                // the one way to bundle what is not required: this feature's own add-on (kind addon, parent = this feature), a neighbour folder on disk. The installer plans
                // the feature first and its bundled add-ons after it, so no requires is needed (and none is possible: the add-on's parent is this feature)
                $own = $this->neighbour($b);
                if ($own === null || ($own['kind'] ?? null) !== 'addon' || ! is_string($own['parent'] ?? null)) {
                    $v[] = $this->v('bundle_not_required', 'bundles', "'{$b}' is bundled but not in requires: the installer would not plan it" . ($this->modulePath !== null && $own === null ? " (and no add-on '{$b}' of this feature is in a neighbour folder of Modules/)" : ''));
                } elseif ($own['parent'] !== $slug) {
                    $v[] = $this->v('bundle_parent_mismatch', 'bundles', "'{$b}' is an add-on of '{$own['parent']}', not of '{$slug}': a feature bundles only its own add-ons without requiring them");
                }
            }
        }
        // a base from before `bundles` refuses the key as unknown; with this requirement it also says why in a sentence ("needs features at level 1... Update the base first")
        if (! in_array('base:features@1', array_map('strval', (array) ($m['requires'] ?? [])), true)) {
            $v[] = $this->v('bundles_need_base_level', 'requires', "a feature with bundles must require 'base:features@1': an older base does not know the key and must say so");
        }

        return $v;
    }

    /** the manifest of the module whose slug is $slug in a folder next to this one (Modules/<Other>/feature.json), or null (no folder known, or none has it) */
    private function neighbour(string $slug): ?array
    {
        if ($this->modulePath === null) {
            return null;
        }
        $modules = dirname(rtrim(str_replace('\\', '/', $this->modulePath), '/'));
        foreach (is_dir($modules) ? (scandir($modules) ?: []) : [] as $dir) {
            $file = "{$modules}/{$dir}/feature.json";
            if ($dir === '.' || $dir === '..' || ! is_file($file)) {
                continue;
            }
            $m = json_decode((string) file_get_contents($file), true);
            if (is_array($m) && ($m['slug'] ?? null) === $slug) {
                return $m;
            }
        }

        return null;
    }

    /** ids unique and snake_case inside each list slot */
    private function listRules(string $name, array $items, string $slug): array
    {
        $v = [];
        $seen = [];
        foreach ($items as $i => $item) {
            if (! is_array($item)) {
                $v[] = $this->v('item_shape', "slots.{$name}.{$i}", 'each item must be an object');
                continue;
            }
            $id = $item['id'] ?? ($item['key'] ?? ($item['section_key'] ?? null));
            if (isset($item['id'])) {
                if (! is_string($id) || ! preg_match('/^[a-z][a-z0-9_.-]*$/D', $id)) {
                    $v[] = $this->v('bad_id', "slots.{$name}.{$i}.id", 'id must be lowercase snake_case');
                } elseif (isset($seen[$id])) {
                    $v[] = $this->v('duplicate_id', "slots.{$name}.{$i}.id", "id '{$id}' appears twice in {$name}");
                }
                $seen[(string) $id] = true;
            }
        }

        return $v;
    }

    /** every `*_key` is a translation key in the feature's own namespace, never free text */
    private function keyRules(array $slots, string $slug): array
    {
        $v = [];
        $walk = function ($node, string $path) use (&$walk, &$v, $slug): void {
            if (! is_array($node)) {
                return;
            }
            foreach ($node as $k => $val) {
                $p = $path . '.' . $k;
                if (is_string($k) && str_ends_with($k, '_key') && $k !== 'section_key' && is_string($val) && ! $this->namespaced($val, $slug)) {
                    $v[] = $this->v('key_not_namespaced', $p, "'{$val}' must be a translation key like '{$slug}::...'");
                } elseif ($k === 'section_key' && is_string($val) && ! $this->namespaced($val, $slug)) {
                    $v[] = $this->v('key_not_namespaced', $p, "'{$val}' must be a translation key like '{$slug}::...'");
                }
                $walk($val, $p);
            }
        };
        $walk($slots, 'slots');

        return $v;
    }

    private function panelRules(array $slots, string $slug, array $m): array
    {
        $v = [];
        $portals = new FeaturePortals();
        foreach ($slots['panel_screens'] ?? [] as $i => $s) {
            if (is_array($s) && ! $portals->isScope($s['scope'] ?? null)) {
                $v[] = $this->v('scope_required', "slots.panel_screens.{$i}.scope", 'every panel screen needs a scope: global, or the name of a portal (lowercase letters, digits and _)');
            }
        }
        foreach ($slots['panel_screens'] ?? [] as $i => $s) {
            if (is_array($s) && array_key_exists('narrow', $s)) {
                foreach (PanelScreenNarrow::problems($s['narrow']) as $why) {
                    $v[] = $this->v('panel_narrow', "slots.panel_screens.{$i}.narrow", $why);
                }
            }
        }
        foreach ($slots['panel_permissions'] ?? [] as $i => $p) {
            $key = is_array($p) ? ($p['key'] ?? $p['id'] ?? null) : null;
            if (! is_string($key) || $key === '') {
                $v[] = $this->v('permission_key', "slots.panel_permissions.{$i}", 'every permission needs a non-empty key');
                continue;
            }
            if ( ! str_starts_with($key, $slug . '.') && ! (is_array($p) && ($p['legacy'] ?? false) === true)) {
                $v[] = $this->v('permission_prefix', "slots.panel_permissions.{$i}", "permission '{$key}' must start with '{$slug}.' (or be marked legacy:true to keep an old slug)");
            }
        }
        foreach ($slots['schedules'] ?? [] as $i => $s) {
            $cmd = is_array($s) ? ($s['command'] ?? null) : null;
            if (is_string($cmd) && ! str_starts_with($cmd, $slug . ':') && ! (is_array($s) && ($s['legacy'] ?? false) === true)) {
                $v[] = $this->v('command_prefix', "slots.schedules.{$i}.command", "command '{$cmd}' must start with '{$slug}:' (or legacy:true)");
            }
        }

        return $v;
    }

    /** UP-1: slots.data.upload_scopes - each scope is slug (starts with the feature slug), max_bytes > 0, allowed_mimes, prefix */
    private function uploadScopeRules(array $data, string $slug): array
    {
        $v = [];
        if (! isset($data['upload_scopes'])) {
            return $v;
        }
        if (! is_array($data['upload_scopes']) || ! array_is_list($data['upload_scopes'])) {
            return [$this->v('upload_scope_shape', 'slots.data.upload_scopes', 'upload_scopes must be a list')];
        }
        $seen = [];
        $seenPrefix = [];
        foreach ($data['upload_scopes'] as $i => $s) {
            $path = "slots.data.upload_scopes.{$i}";
            if (! is_array($s)) {
                $v[] = $this->v('upload_scope_shape', $path, 'each upload scope must be an object');

                continue;
            }
            $scopeSlug = $s['slug'] ?? null;
            if (! is_string($scopeSlug) || ! str_starts_with($scopeSlug, $slug . '_')) {
                $v[] = $this->v('upload_scope_slug', "{$path}.slug", "scope slug must start with '{$slug}_'");
            } elseif (isset($seen[$scopeSlug])) {
                $v[] = $this->v('upload_scope_duplicate', "{$path}.slug", "scope '{$scopeSlug}' appears twice");
            }
            $seen[(string) $scopeSlug] = true;
            $prefix = $s['prefix'] ?? null;
            if (is_string($prefix) && preg_match('/^[a-z0-9][a-z0-9_-]{0,62}$/', $prefix) === 1) {
                // slugs hold no '-', so '<slug>' or '<slug>-...' can never be another feature's prefix; the base's own are refused outright
                if (in_array($prefix, \App\Support\Uploads\UploadScopes::RESERVED_PREFIXES, true)) {
                    $v[] = $this->v('upload_scope_prefix', "{$path}.prefix", "prefix '{$prefix}' belongs to the base");
                } elseif ($prefix !== $slug && ! str_starts_with($prefix, $slug . '-')) {
                    $v[] = $this->v('upload_scope_prefix', "{$path}.prefix", "prefix must be '{$slug}' or start with '{$slug}-'");
                } elseif (isset($seenPrefix[$prefix])) {
                    $v[] = $this->v('upload_scope_prefix', "{$path}.prefix", "prefix '{$prefix}' is used by two scopes");
                }
                $seenPrefix[$prefix] = true;
            }
            try {
                new \App\Support\Uploads\UploadScope(
                    is_string($scopeSlug) ? $scopeSlug : 'x_invalid',
                    is_int($s['max_bytes'] ?? null) ? $s['max_bytes'] : 0,
                    is_array($s['allowed_mimes'] ?? null) ? $s['allowed_mimes'] : [],
                    is_string($s['prefix'] ?? null) ? $s['prefix'] : '',
                );
            } catch (\InvalidArgumentException $e) {
                $v[] = $this->v('upload_scope_shape', $path, $e->getMessage());
            }
        }

        return $v;
    }

    /** slots.data.secrets: the settings keys (and table columns) of the feature that hold a secret, so they are stored encrypted and never logged or flashed */
    private function secretRules(array $data): array
    {
        if (! isset($data['secrets'])) {
            return [];
        }
        $s = $data['secrets'];
        if (! is_array($s) || array_is_list($s) || array_diff(array_keys($s), ['settings', 'columns'])) {
            return [$this->v('secrets_shape', 'slots.data.secrets', 'secrets must be an object with settings (a list of settings keys) and optionally columns')];
        }
        $v = [];
        foreach ((array) ($s['settings'] ?? []) as $i => $key) {
            if (! is_string($key) || ! preg_match('/^[a-z0-9_.\-]{1,100}$/D', $key)) {
                $v[] = $this->v('secrets_key', "slots.data.secrets.settings.{$i}", 'a secret key is a lowercase settings key (letters, digits, _ . -)');
            }
        }
        if (isset($s['settings']) && (! is_array($s['settings']) || ! array_is_list($s['settings']) || count($s['settings']) !== count(array_unique($s['settings'])))) {
            $v[] = $this->v('secrets_key', 'slots.data.secrets.settings', 'settings must be a list of different keys');
        }
        foreach ((array) ($s['columns'] ?? []) as $i => $c) {
            if (! is_array($c) || ! is_string($c['table'] ?? null) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $c['table']) || ! is_string($c['column'] ?? null) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $c['column'])) {
                $v[] = $this->v('secrets_column', "slots.data.secrets.columns.{$i}", 'each column entry needs a literal table and column');
            }
        }

        return $v;
    }

    private function dataRules(array $data, string $slug): array
    {
        $v = array_merge($this->uploadScopeRules($data, $slug), $this->secretRules($data));
        foreach (['tables', 'reads', 'grandfathered'] as $k) {
            if (isset($data[$k]) && (! is_array($data[$k]) || array_filter($data[$k], fn ($t) => ! is_string($t) || ! preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)?$/D', $t)))) {
                $v[] = $this->v('table_not_literal', "slots.data.{$k}", "{$k} must be a list of literal table (or table.column) names");
            }
        }
        $kinds = ['unique_key', 'foreign_key', 'check', 'trigger', 'not_null_column', 'other', 'dml', 'retired_column'];
        foreach ((array) ($data['alters'] ?? []) as $i => $a) {
            $ok = is_array($a)
                && is_string($a['table'] ?? null) && ($a['table'] === '*' || preg_match('/^[a-z][a-z0-9_]*$/D', $a['table']))
                && in_array($a['kind'] ?? null, $kinds, true)
                && is_string($a['reason'] ?? null) && trim($a['reason']) !== ''
                && ($a['table'] !== '*' || ($a['kind'] ?? null) === 'dml')
                && (($a['kind'] ?? null) !== 'retired_column' || (is_string($a['column'] ?? null) && preg_match('/^[a-z][a-z0-9_]*$/D', $a['column'])))
                && ($a['table'] !== '*' || ($a['kind'] ?? null) !== 'retired_column');
            if (! $ok) {
                $v[] = $this->v('alters_shape', "slots.data.alters.{$i}", 'each alters entry needs table (literal, or "*" for kind dml only), kind (' . implode('|', $kinds) . ') and a reason; retired_column also needs the literal column');
            }
        }
        if (isset($data['alters']) && ! is_array($data['alters'])) {
            $v[] = $this->v('alters_shape', 'slots.data.alters', 'alters must be a list');
        }
        $old = (array) ($data['grandfathered'] ?? []);
        foreach ((array) ($data['tables'] ?? []) as $t) {
            if (is_string($t) && ! str_starts_with($t, "f_{$slug}__") && ! in_array($t, $old, true)) {
                $v[] = $this->v('table_prefix', 'slots.data.tables', "table '{$t}' must be named f_{$slug}__<name> or be listed in data.grandfathered");
            }
        }

        return $v;
    }

    private function routeRules(array $routes): array
    {
        $v = [];
        foreach ($routes as $kind => $r) {
            $files = [];
            if (is_array($r) && isset($r['file'])) {
                $files[] = $r['file'];
            }
            foreach ($files as $f) {
                if (! is_string($f) || str_contains($f, '..') || str_starts_with($f, '/') || preg_match('/^[A-Za-z]:/', $f)) {
                    $v[] = $this->v('route_path', "slots.routes.{$kind}.file", 'route file must be a relative path inside the module');
                }
            }
        }

        return $v;
    }

    private function folderRules(array $m, string $slug): array
    {
        $v = [];
        $base = $this->modulePath;
        // F2b: a catalogue name only comes from the signed first-party module (needs the folder to hash it)
        $reason = ($this->catalogue ?? FirstPartyCatalogue::default())->problemInFull($slug, $base);
        if ($reason !== null) {
            $v[] = $this->v('first_party_name', 'slug', $reason);
        }
        $routes = $m['slots']['routes'] ?? [];
        foreach ($routes as $kind => $r) {
            if (is_array($r) && is_string($r['file'] ?? null) && ! str_contains($r['file'], '..')) {
                $real = realpath($base . '/' . $r['file']);
                if ($real === false || ! str_starts_with(str_replace('\\', '/', $real), str_replace('\\', '/', (string) realpath($base)) . '/')) {
                    $v[] = $this->v('route_file_missing', "slots.routes.{$kind}.file", "route file '{$r['file']}' does not exist inside the module");
                }
            }
        }
        // S7: the seeders feature:install runs are the module's own, by full class name, and the file must be there
        $seeders = $m['slots']['data']['seeders'] ?? [];
        if (! is_array($seeders) || ! array_is_list($seeders)) {
            $v[] = $this->v('seeders_shape', 'slots.data.seeders', 'seeders must be a list of class names');
        } else {
            $own = 'Modules\\' . basename((string) $base) . '\\Database\\Seeders\\';
            foreach ($seeders as $i => $class) {
                if (! is_string($class) || ! str_starts_with($class, $own) || ! preg_match('/^[A-Za-z0-9_]+$/D', substr($class, strlen($own)))) {
                    $v[] = $this->v('seeder_not_own', "slots.data.seeders.{$i}", "a seeder must be {$own}<Name>: the feature runs its own seeders only");
                } elseif (! is_file($base . '/Database/Seeders/' . substr($class, strlen($own)) . '.php')) {
                    $v[] = $this->v('seeder_file_missing', "slots.data.seeders.{$i}", "seeder file Database/Seeders/" . substr($class, strlen($own)) . '.php does not exist inside the module');
                }
            }
        }
        // S8: the backfills feature:install runs after the seeders: the module's own classes under Database/Backfills
        $backfills = $m['slots']['data']['backfills'] ?? [];
        if (! is_array($backfills) || ! array_is_list($backfills)) {
            $v[] = $this->v('backfills_shape', 'slots.data.backfills', 'backfills must be a list of class names');
        } else {
            $ownBackfills = 'Modules\\' . basename((string) $base) . '\\Database\\Backfills\\';
            foreach ($backfills as $i => $class) {
                if (! is_string($class) || ! str_starts_with($class, $ownBackfills) || ! preg_match('/^[A-Za-z0-9_]+$/D', substr($class, strlen($ownBackfills)))) {
                    $v[] = $this->v('backfill_not_own', "slots.data.backfills.{$i}", "a backfill must be {$ownBackfills}<Name>: the feature runs its own backfills only");
                } elseif (! is_file($base . '/Database/Backfills/' . substr($class, strlen($ownBackfills)) . '.php')) {
                    $v[] = $this->v('backfill_file_missing', "slots.data.backfills.{$i}", 'backfill file Database/Backfills/' . substr($class, strlen($ownBackfills)) . '.php does not exist inside the module');
                } elseif (class_exists($class) && ! is_subclass_of($class, \App\Contracts\FeatureBackfill::class)) {
                    $v[] = $this->v('backfill_not_a_backfill', "slots.data.backfills.{$i}", "{$class} must implement App\Contracts\FeatureBackfill");
                }
            }
        }
        // the upgrade tasks feature:install and feature:upgrade run once, after the migrations: the module's own classes under Database/UpgradeTasks
        $tasks = $m['slots']['data']['upgrade_tasks'] ?? [];
        if (! is_array($tasks) || ! array_is_list($tasks)) {
            $v[] = $this->v('upgrade_tasks_shape', 'slots.data.upgrade_tasks', 'upgrade_tasks must be a list of class names');
        } else {
            $ownTasks = 'Modules\\' . basename((string) $base) . '\\Database\\UpgradeTasks\\';
            foreach ($tasks as $i => $class) {
                if (! is_string($class) || ! str_starts_with($class, $ownTasks) || ! preg_match('/^[A-Za-z0-9_]+$/D', substr($class, strlen($ownTasks)))) {
                    $v[] = $this->v('upgrade_task_not_own', "slots.data.upgrade_tasks.{$i}", "an upgrade task must be {$ownTasks}<Name>: the feature runs its own tasks only");
                } elseif (! is_file($base . '/Database/UpgradeTasks/' . substr($class, strlen($ownTasks)) . '.php')) {
                    $v[] = $this->v('upgrade_task_file_missing', "slots.data.upgrade_tasks.{$i}", 'upgrade task file Database/UpgradeTasks/' . substr($class, strlen($ownTasks)) . '.php does not exist inside the module');
                } elseif (class_exists($class) && ! is_subclass_of($class, \App\Contracts\FeatureUpgradeTask::class)) {
                    $v[] = $this->v('upgrade_task_not_a_task', "slots.data.upgrade_tasks.{$i}", "{$class} must implement App\Contracts\FeatureUpgradeTask");
                }
            }
        }
        $studly = str_replace(' ', '', ucwords(str_replace('_', ' ', $slug)));
        $allowedNs = isset($m['namespace']) && is_string($m['namespace']) ? $m['namespace'] : 'Modules\\' . $studly;
        if (isset($m['namespace']) && is_string($m['namespace'])) {
            $own = 'Modules\\' . basename((string) $base);
            if ($m['namespace'] !== $own && ! str_starts_with($m['namespace'], $own . '\\')) {
                $v[] = $this->v('namespace_not_own', 'namespace', "namespace must be {$own} or sit under it: another module's namespace (or Modules\\ alone) would let a manifest point at code it does not own");
            }
        }
        if (is_file($base . '/feature.json') && filesize($base . '/feature.json') > self::MAX_MANIFEST_BYTES) {
            $v[] = $this->v('manifest_size', 'feature.json', 'feature.json is larger than ' . self::MAX_MANIFEST_BYTES . ' bytes');
        }
        if (is_dir($base)) {
            // every PHP file of the module, whatever the folder (Actions/, Support/, Tests/ ...)
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->getExtension() !== 'php' || str_contains(str_replace('\\', '/', $f->getPathname()), '/vendor/') || str_contains(str_replace('\\', '/', $f->getPathname()), '/node_modules/')) {
                    continue;
                }
                $head = (string) file_get_contents($f->getPathname(), false, null, 0, 4000);
                if (preg_match('/^namespace\s+([^;]+);/m', $head, $nm) && $nm[1] !== $allowedNs && ! str_starts_with($nm[1], $allowedNs . '\\')) {
                    $v[] = $this->v('namespace', str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1)), "namespace '{$nm[1]}' must be {$allowedNs} (or declare an explicit 'namespace' exception)");
                }
            }
        }
        $dmlOk = array_merge((array) ($m['slots']['data']['tables'] ?? []), array_column(array_filter((array) ($m['slots']['data']['alters'] ?? []), fn ($a) => is_array($a) && ($a['kind'] ?? null) === 'dml'), 'table'));
        foreach (glob($base . '/Database/Migrations/*.php') ?: [] as $f) {
            foreach (MigrationScanner::dml(MigrationScanner::upSource((string) file_get_contents($f)), $slug, array_map('strval', $dmlOk)) as $w) {
                $v[] = $this->v('migration_dml', 'Database/Migrations/' . basename($f), "write outside the feature: {$w} (declare it in slots.data.alters with kind dml and a reason)");
            }
        }
        $legacy = (array) ($m['slots']['data']['legacy_fk_migrations'] ?? []);
        $migDir = $base . '/Database/Migrations';
        if (is_dir($migDir)) {
            foreach (glob($migDir . '/*.php') ?: [] as $f) {
                $src = (string) file_get_contents($f);
                if ($this->mentionsUsersForeignKey($src) && ! in_array(basename($f), $legacy, true)) {
                    $v[] = $this->v('fk_on_users', 'Database/Migrations/' . basename($f), 'a foreign key on users is not allowed (list it in slots.data.legacy_fk_migrations only for an old, documented migration)');
                }
            }
        }

        return $v;
    }

    /** every way a migration can put a foreign key on users: explicit table, Laravel's inference, raw SQL */
    private function mentionsUsersForeignKey(string $src): bool
    {
        foreach ([
            '/constrained\(\s*(?:table:\s*)?["\']users["\']/i',
            '/\bon\(\s*(?:table:\s*)?["\']users["\']/i',
            '/foreignId\(\s*["\']user_id["\']\s*\)[^;]*->constrained\(\s*\)/is',
            '/foreignIdFor\([^)]*User::class[^)]*\)[^;]*->constrained\(\s*\)/is',
            '/REFERENCES\s+[`"\[]?users[`"\]]?\s*\(/i',
        ] as $re) {
            if (preg_match($re, $src)) {
                return true;
            }
        }

        return false;
    }

    private function namespaced(string $key, string $slug): bool
    {
        return $slug !== '' && str_starts_with($key, $slug . '::') && strlen($key) > strlen($slug) + 2;
    }

    /**
     * A slot a required feature declares (`manifest_slots`) is registered by that feature's provider, so when the owner is not loaded in this
     * process every feature that uses the slot reads as a typo (resign-dev voice_rooms: unknown_slot wallet_charge_types while Wallet was stale,
     * 2026-11-30). The message then names the owner and what is known of why it is not loaded: switched off, a switch file that cannot be read,
     * or on and still not loaded (a stale signature, a refusal of the registry, a broken manifest: this class does not check which).
     * It reads feature.json files and the switch file only, like the rest of this class.
     */
    private function unknownSlotMessage(string $name, array $m, string $slug): string
    {
        $plain = "'{$name}' is not an official slot";
        if ($this->modulePath === null) {
            return $plain;
        }
        $required = array_map(static fn ($x): string => explode('@', is_string($x) ? $x : '', 2)[0], is_array($m['requires'] ?? null) ? array_values($m['requires']) : []);
        foreach (glob(dirname($this->modulePath) . '/*/feature.json') ?: [] as $file) {
            $owner = json_decode((string) file_get_contents($file), true);
            if (! is_array($owner) || ! is_string($owner['slug'] ?? null) || ! in_array($owner['slug'], $required, true) || ! isset(self::declaredSlots($owner)[$name])) {
                continue;
            }
            $o = $owner['slug'];
            $declared = "'{$name}' is declared by {$o} (Modules/" . basename(dirname($file)) . "), which this feature requires, but {$o} is not loaded in this process, so nothing registered the slot";
            $state = $this->switchState(basename(dirname($file)));

            return match (true) {
                $state === 'off' => "{$declared}: {$o} is off in modules_statuses.json. Open it (php artisan feature:open {$o}), then check this feature again.",
                $state === 'on' => "{$declared}: {$o} is on, so something else kept it out: a stale signature (its folder changed since it was signed), a refusal of the registry, or a broken feature.json. Check it with php artisan feature:validate {$o}; if its signature is stale, re-sign it first, then this feature: resign-dev.sh {$o} {$slug}",
                default => "{$declared}: modules_statuses.json could not be read ({$state}), so whether {$o} is on is not known. Fix the switch file, then check it with php artisan feature:validate {$o}.",
            };
        }

        return $plain;
    }

    /** 'on' / 'off' for the module folder in this install's switch file (a missing file means every module off), or why the file could not be read */
    private function switchState(string $folder): string
    {
        try {
            $file = (string) config('modules.activators.file.statuses-file');

            return ((new ModuleStatuses($file, dirname((string) $this->modulePath)))->all()[$folder] ?? false) === true ? 'on' : 'off';
        } catch (\Throwable $e) {
            return $e->getMessage() !== '' ? $e->getMessage() : $e::class;
        }
    }

    /** @return array{code:string,path:string,message:string} */
    private function v(string $code, string $path, string $message): array
    {
        return ['code' => $code, 'path' => $path, 'message' => $message];
    }
}
