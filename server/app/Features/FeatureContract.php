<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Support\Arr;

/**
 * The feature contract, read from the files of one module (nothing is booted, no database).
 *
 * Every item is `na` (nothing in the module asks for it), `ok` or `missing`, with the exact file and line of each gap. A REQUIRED
 * item that is missing fails `feature:validate` and the install; an optional one is only reported. docs/FEATURE-CONTRACT.md says why
 * each item is required or optional.
 */
final class FeatureContract
{
    /** id => [required, label] */
    public const ITEMS = [
        'switch' => [true, 'app switch'],
        'notifications' => [true, 'notification templates'],
        'translations' => [true, 'translation keys the code asks for'],
        'permissions' => [true, 'panel permissions'],
        'tables' => [true, 'tables'],
        'files' => [true, 'declared files and commands'],
        'ui_kit' => [true, 'panel screens built from the panel kit'],
        'ui_kit_app' => [false, 'app screens built from the app kit (a gate at signing, see AppKitGuard)'],
        'feature_text' => [true, 'feature name and description, translated'],
        'terminology' => [true, 'texts use the glossary words (docs/GLOSSARY.md)'],
        'translations_ar' => [false, 'Arabic for the keys the code asks for'],
        'notifications_ar' => [false, 'Arabic notification texts'],
        'menu' => [false, 'panel menu entry for each screen'],
        'portals' => [false, 'the portal of a panel screen is one a catalogue feature provides (a warning: a typo would hide the screen)'],
        'panel_scope' => [false, 'each panel screen declares `narrow`: "none" or {model, column} (a warning for now: the one-panel phase hides an undeclared screen from a region / country account)'],
        'settings' => [false, 'panel settings'],
        'events' => [false, 'events'],
        'uploads' => [false, 'upload scopes'],
        'schedules' => [false, 'scheduled commands'],
        'logs' => [false, 'log channels'],
        'docs' => [false, 'FEATURE.md and CHANGELOG.md'],
        'tests' => [true, 'tests of the feature itself'],
        'secrets' => [false, 'secret settings keys declared in slots.data.secrets (the vault encrypts them; every other list of secrets is fed from here)'],
        'slots' => [false, 'slots filled'],
        'services' => [false, 'outside services the code leans on are named in requires_services'],
        'packages' => [true, 'composer packages the module asks for are in composer.lock'],
    ];

    /** @var array<string,list<array{0:string,1:string}>> */
    private array $files = [];

    private ?array $baseCache = null;

    public function __construct(private readonly string $modulesPath, private readonly ?string $basePath = null, private readonly ?string $appRepo = null)
    {
    }

    /** @return list<string> module folders that have a feature.json */
    public function dirs(): array
    {
        $out = [];
        foreach (is_dir($this->modulesPath) ? (scandir($this->modulesPath) ?: []) : [] as $d) {
            if ($d !== '.' && $d !== '..' && is_file("{$this->modulesPath}/{$d}/feature.json")) {
                $out[] = $d;
            }
        }
        sort($out, SORT_STRING);

        return $out;
    }

    /**
     * @return array{dir:string,slug:string,kind:string,items:array<string,array{required:bool,label:string,status:string,count:int,findings:list<array{file:string,line:int,message:string}>}>}
     */
    public function inspect(string $dir): array
    {
        $root = "{$this->modulesPath}/{$dir}";
        $m = json_decode((string) @file_get_contents("{$root}/feature.json"), true);
        $m = is_array($m) ? $m : [];
        $slug = is_string($m['slug'] ?? null) ? $m['slug'] : $dir;
        $slots = is_array($m['slots'] ?? null) ? $m['slots'] : [];
        $items = [];
        foreach (self::ITEMS as $id => [$req, $label]) {
            $items[$id] = ['required' => $req, 'label' => $label, 'status' => 'na', 'count' => 0, 'findings' => []];
        }
        $put = function (string $id, int $checked, array $findings) use (&$items): void {
            $items[$id]['count'] = $checked;
            $items[$id]['findings'] = $findings;
            $items[$id]['status'] = $findings !== [] ? 'missing' : ($checked > 0 ? 'ok' : 'na');
        };

        $this->switchItem($put, $m, $slots, $dir);
        $this->notificationItems($put, $m, $slots, $dir, $slug);
        $this->translationItems($put, $m, $dir, $slug);
        $this->terminologyItem($put, $dir);
        $this->panelItems($put, $slots, $dir);
        $this->portalItem($put, $m, $slots, $dir);
        $this->panelScopeItem($put, $slots, $dir);
        $this->dataItems($put, $slots, $dir);
        $this->secretsItem($put, $slots, $dir);
        $this->codeItems($put, $slots, $dir);
        $this->uiKitItem($put, $dir);
        $this->appKitItem($put, $slug);
        $this->servicesItem($put, $m, $dir);
        $this->packagesItem($put, $dir);

        $docs = [];
        foreach (['FEATURE.md', 'CHANGELOG.md'] as $f) {
            if (! is_file("{$root}/{$f}")) {
                $docs[] = ['file' => "Modules/{$dir}/{$f}", 'line' => 0, 'message' => "{$f} does not exist"];
            }
        }
        $put('docs', 2, $docs);
        $methods = 0;
        $testFiles = 0;
        foreach ($this->files($dir, true) as [$rel, $src]) {
            if (str_starts_with($rel, 'Tests/') && str_ends_with($rel, 'Test.php')) {
                $testFiles++;
                $methods += preg_match_all('/function\s+test_?[A-Za-z0-9_]*\s*\(|#\[Test\]|@test(?![A-Za-z])/', $src);
            }
        }
        $put('tests', 1, $methods > 0 ? [] : [['file' => "Modules/{$dir}/Tests", 'line' => 0, 'message' => $testFiles === 0 ? 'the module has no *Test.php of its own' : 'the *Test.php files of the module hold no test method']]);
        $items['tests']['count'] = $methods;
        $filled = array_keys(array_filter($slots, static fn ($v) => $v !== [] && $v !== null));
        $items['slots']['count'] = count($filled);
        $items['slots']['status'] = $filled === [] ? 'na' : 'ok';

        return ['dir' => $dir, 'slug' => $slug, 'kind' => (string) ($m['kind'] ?? ''), 'items' => $items, 'slots' => $filled];
    }

    /**
     * @param bool $atInstall true when a server installs the module: the tests are checked when the module is SIGNED (the deploy does not ship the Tests folder of a module, so
     *                        a buyer's copy has none), like ui_kit_app
     * @return list<array{code:string,path:string,message:string}> the gaps of the REQUIRED items, as validator violations
     */
    public function violations(string $dir, bool $atInstall = false): array
    {
        $out = [];
        foreach ($this->inspect($dir)['items'] as $id => $it) {
            if (! $it['required'] || ($atInstall && $id === 'tests')) {
                continue;
            }
            foreach ($it['findings'] as $f) {
                $out[] = ['code' => 'contract_' . $id, 'path' => $f['file'] . ($f['line'] > 0 ? ':' . $f['line'] : ''), 'message' => $f['message']];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ items

    private function switchItem(callable $put, array $m, array $slots, string $dir): void
    {
        $api = isset($slots['routes']['api']);
        $f = [];
        if ($api && empty($m['app_switch'])) {
            $f[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $this->jsonLine($dir, '"routes"'), 'message' => 'the feature has API routes and no app_switch: the app and the admin cannot turn it off'];
        }
        $put('switch', $api ? 1 : 0, $f);
    }

    private function notificationItems(callable $put, array $m, array $slots, string $dir, string $slug): void
    {
        $declared = [];
        $declaredTypes = [];
        $missingAr = [];
        foreach ((array) ($slots['notification_types'] ?? []) as $i => $e) {
            if (is_array($e) && is_string($e['key'] ?? null)) {
                $declared[$e['key']] = true;
                if (is_string($e['type'] ?? null)) {
                    $declaredTypes[$e['type']] = true;
                }
                if (! is_string($e['texts']['ar']['body'] ?? null)) {
                    $missingAr[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $this->jsonLine($dir, '"' . $e['key'] . '"'), 'message' => "notification '{$e['key']}' has no Arabic text"];
                }
            }
        }
        $put('notifications_ar', count($declared), $missingAr);

        $catalogue = $this->baseEvents();
        $providerSrc = '';
        foreach ($this->files($dir) as [$rel, $src]) {
            if (str_starts_with($rel, 'Providers/')) {
                $providerSrc .= $src;
            }
        }
        $checked = 0;
        $f = [];
        foreach ($this->files($dir) as [$rel, $src]) {
            if (preg_match_all('/Notifier::(?:send|sendSafely|render|renderSafely)\(\s*([\'"])([a-z][a-z0-9_.]*)\1/', $src, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[2] as [$key, $off]) {
                    $checked++;
                    if (! isset($declared[$key]) && ! isset($catalogue[$key])) {
                        $f[] = $this->at($dir, $rel, $src, $off, "the code sends the notification '{$key}' and no template exists for it (declare it in slots.notification_types): the send is skipped silently");
                    }
                }
            }
            if (preg_match_all('/Notify::feature\(\s*[\'"][a-z_]+[\'"]\s*,\s*([^)]+?)\s*\)/', $src, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[1] as [$expr, $off]) {
                    $type = null;
                    $constName = null;
                    if (preg_match('/^([\'"])([a-z][a-z0-9_.]*)\1$/', $expr, $q)) {
                        $type = $q[2];
                    } elseif (preg_match('/^(?:self|static|[A-Za-z_\\\\]+)::([A-Z][A-Z0-9_]*)$/', $expr, $q) && preg_match('/const\s+' . $q[1] . '\s*=\s*([\'"])([a-z][a-z0-9_.]*)\1/', $src, $c)) {
                        $type = $c[2];
                        $constName = $q[1];
                    }
                    if ($type === null) {
                        continue;
                    }
                    $checked++;
                    $registered = isset($declaredTypes[$type]) || isset($declared[$type]) || str_contains($providerSrc, "'{$type}'") || str_contains($providerSrc, "\"{$type}\"") || isset($catalogue[$type]) || ($constName !== null && preg_match('/::' . $constName . '\b/', $providerSrc) === 1);
                    if (! $registered) {
                        $f[] = $this->at($dir, $rel, $src, $off, "the code pushes with the type '{$type}' and no provider or slots.notification_types registers it: the user cannot switch it on or off");
                    }
                }
            }
        }
        $put('notifications', $checked, $f);
    }

    /** a feature's own texts (Resources/lang, ar and en) may not carry a word the glossary retired */
    private function terminologyItem(callable $put, string $dir): void
    {
        $langDir = "{$this->modulesPath}/{$dir}/Resources/lang";
        $findings = [];
        $checked = 0;
        foreach (['ar', 'en'] as $lang) {
            $texts = \App\Support\I18n\Glossary::textsOf($langDir, $lang);
            $checked += count($texts);
            foreach (\App\Support\I18n\Glossary::violations($texts, $lang) as $v) {
                $file = str_starts_with($v['key'], "{$lang}.json:") ? "{$lang}.json" : "{$lang}/" . explode('.', $v['key'], 2)[0] . '.php';
                $findings[] = ['file' => "Modules/{$dir}/Resources/lang/{$file}", 'line' => 0, 'message' => "'{$v['key']}' says '{$v['word']}': use {$v['use']}"];
            }
        }
        $put('terminology', $checked, $findings);
    }

    private function translationItems(callable $put, array $m, string $dir, string $slug): void
    {
        $aliases = $this->aliases($dir, $slug);
        $text = [];
        foreach (['name', 'description'] as $k) {
            $key = is_array($m[$k] ?? null) ? ($m[$k]['key'] ?? null) : null;
            if (! is_string($key)) {
                $text[] = ['file' => "Modules/{$dir}/feature.json", 'line' => 0, 'message' => "feature.json has no {$k} (a {\"key\": \"{$slug}::feature.{$k}\"} translation key)"];

                continue;
            }
            if (is_string($key) && preg_match('/^([a-z0-9_-]+)::([A-Za-z0-9_.-]+)$/', $key, $x)) {
                foreach (['en', 'ar'] as $lang) {
                    if (! $this->hasKey($dir, $lang, $x[2])) {
                        $text[] = ['file' => "Modules/{$dir}/Resources/lang/{$lang}/" . explode('.', $x[2])[0] . '.php', 'line' => 0, 'message' => "{$k} key '{$key}' has no {$lang} text"];
                    }
                }
            }
        }
        $put('feature_text', 2, $text);

        $checked = 0;
        $en = [];
        $ar = [];
        $seen = [];
        foreach ($this->files($dir) as [$rel, $src]) {
            if (! preg_match_all('/(?:__|trans|trans_choice|@lang)\(\s*([\'"])([a-z0-9_-]+)::([A-Za-z0-9_.-]+)\1/', $src, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                continue;
            }
            foreach ($mm as $hit) {
                [$ns, $key, $off] = [$hit[2][0], $hit[3][0], $hit[0][1]];
                if (preg_match('/[._-]$/', $key)) {
                    continue; // the rest of the key is built at run time ('group.prefix_' . $x): nothing to check from the file
                }
                $owner = in_array($ns, $aliases, true) ? $dir : $this->moduleOfNamespace($ns);
                $checked++;
                if ($owner === null) {
                    continue; // a vendor package's namespace (nothing in Modules/ can prove its key missing)
                }
                $id = "{$owner}|{$key}";
                if (isset($seen[$id . '|' . $rel])) {
                    continue;
                }
                $seen[$id . '|' . $rel] = true;
                if (! $this->hasKey($owner, 'en', $key)) {
                    $en[] = $this->at($dir, $rel, $src, $off, "the key '{$ns}::{$key}' is used and has no English text (the user would see the raw key)");
                } elseif (! $this->hasKey($owner, 'ar', $key)) {
                    $ar[] = $this->at($dir, $rel, $src, $off, "the key '{$ns}::{$key}' has English but no Arabic text");
                }
            }
        }
        $put('translations', $checked, $en);
        $put('translations_ar', $checked, $ar);
    }

    /** U1: a warning, never a failure - a screen that declared nothing still works; an invalid declaration is refused by the validator and the registrar */
    private function panelScopeItem(callable $put, array $slots, string $dir): void
    {
        $f = [];
        $checked = 0;
        foreach ((array) ($slots['panel_screens'] ?? []) as $s) {
            if (! is_array($s)) {
                continue;
            }
            $checked++;
            $id = (string) ($s['id'] ?? '?');
            $line = $this->jsonLine($dir, '"' . $id . '"');
            if (! array_key_exists('narrow', $s)) {
                $f[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $line, 'message' => "the screen '{$id}' does not declare `narrow`: \"none\", or {model, column} of the country id it is narrowed by"];
            } elseif (($why = PanelScreenNarrow::problems($s['narrow'])) !== []) {
                $f[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $line, 'message' => "the screen '{$id}' has an invalid `narrow`: " . implode('; ', $why)];
            }
        }
        $put('panel_scope', $checked, $f);
    }

    /** a screen of a portal that nobody in the catalogue (nor this feature) provides never shows: a typo looks exactly like a portal that is not installed */
    private function portalItem(callable $put, array $m, array $slots, string $dir): void
    {
        $known = array_merge((new FeaturePortals())->portals(), is_array($m['provides']['portals'] ?? null) ? $m['provides']['portals'] : []);
        $f = [];
        $checked = 0;
        foreach ((array) ($slots['panel_screens'] ?? []) as $s) {
            if (! is_array($s)) {
                continue;
            }
            $names = array_merge([$s['scope'] ?? 'global'], is_array($s['portals'] ?? null) ? array_keys($s['portals']) : []);
            foreach (array_unique(array_filter($names, 'is_string')) as $name) {
                $checked++;
                if ($name !== 'global' && ! in_array($name, $known, true)) {
                    $f[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $this->jsonLine($dir, '"' . ($s['id'] ?? $name) . '"'), 'message' => "the screen '" . ($s['id'] ?? '?') . "' names the portal '{$name}' and no feature of the catalogue provides it (provides.portals): a typo, or a feature that is not installed"];
                }
            }
        }
        $put('portals', $checked, $f);
    }

    private function panelItems(callable $put, array $slots, string $dir): void
    {
        $own = [];
        foreach ((array) ($slots['panel_permissions'] ?? []) as $p) {
            $k = is_array($p) ? ($p['key'] ?? $p['id'] ?? null) : null;
            if (is_string($k)) {
                $own[$k] = true;
            }
        }
        $known = $own + $this->basePermissions();
        $f = [];
        $checked = 0;
        $menuUris = [];
        $leaves = [];
        $walk = function (array $nodes) use (&$walk, &$leaves): void {
            foreach ($nodes as $n) {
                if (! is_array($n)) {
                    continue;
                }
                if (! empty($n['children']) && is_array($n['children'])) {
                    $walk($n['children']);
                } elseif (isset($n['uri'])) {
                    $leaves[] = $n;
                }
            }
        };
        $walk((array) ($slots['panel_menu'] ?? []));
        foreach ($leaves as $n) {
            $uri = (string) $n['uri'];
            $menuUris[] = $uri;
            $checked++;
            $perm = $n['permission'] ?? null;
            $line = $this->jsonLine($dir, '"' . $uri . '"');
            if (array_key_exists('platform_only', $n) && ! is_bool($n['platform_only'])) {
                $f[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $line, 'message' => "the menu entry '{$uri}' has platform_only that is not true or false"];
            }
            if (($n['platform_only'] ?? false) === true && (! is_string($perm) || $perm === '')) {
                // the sidebar shows it to the platform administrator (the administrator role or the '*' grant) and to nobody else, whatever the role bindings say (MenuVisibility): no permission to declare
            } elseif (! is_string($perm) || $perm === '') {
                $f[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $line, 'message' => "the menu entry '{$uri}' has no permission: every admin sees it"];
            } elseif (! isset($known[$perm])) {
                $f[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $line, 'message' => "the menu entry '{$uri}' asks for the permission '{$perm}' and nothing declares it (slots.panel_permissions)"];
            }
        }
        $menu = [];
        foreach ((array) ($slots['panel_screens'] ?? []) as $s) {
            if (! is_array($s)) {
                continue;
            }
            $path = (string) ($s['path'] ?? '');
            if ($path === '') {
                continue; // a portal-only screen (login, home): its door is the portal, not a menu page
            }
            $checked++;
            $line = $this->jsonLine($dir, '"' . ($s['id'] ?? $path) . '"');
            $ctl = $this->controllerFile((string) ($s['controller'] ?? ''));
            $src = $ctl !== null && is_file($ctl) ? (string) file_get_contents($ctl) : null;
            $inMenu = false;
            $menuPerm = false;
            foreach ($leaves as $n) {
                if (($n['uri'] ?? null) === $path) {
                    $inMenu = true;
                    $menuPerm = (is_string($n['permission'] ?? null) && $n['permission'] !== '') || ($n['platform_only'] ?? false) === true;
                }
            }
            if (! $inMenu && $path !== '') {
                $menu[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $line, 'message' => "the screen '{$path}' has no panel_menu entry (fine only if another page links to it)"];
            }
            if ($src !== null && ! $menuPerm && ! preg_match('/permission_name|permission|->can\(|Admin::user\(\)|middleware\(/i', $src)) {
                // report only: the admin group's admin.rbac (EnforceResourcePermission) may gate it by its route, which a file read cannot prove either way
                $menu[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $line, 'message' => "the screen '{$path}' has no permission of its own: neither a menu entry with a permission nor a permission check in its controller (review: is it gated by admin.rbac on its route?)"];
            }
        }
        $put('permissions', $checked, $f);
        $put('menu', count((array) ($slots['panel_screens'] ?? [])), $menu);
        $put('settings', count((array) ($slots['panel_settings'] ?? [])), []);
    }

    private function dataItems(callable $put, array $slots, string $dir): void
    {
        $declared = array_flip(array_map('strval', array_merge((array) ($slots['data']['tables'] ?? []), (array) ($slots['data']['grandfathered'] ?? []))));
        $f = [];
        $checked = 0;
        $root = "{$this->modulesPath}/{$dir}";
        foreach (glob($root . '/Database/Migrations/*.php') ?: [] as $file) {
            $src = MigrationScanner::upSource((string) file_get_contents($file));
            if (preg_match_all('/Schema::create\(\s*([\'"])([A-Za-z0-9_]+)\1/', $src, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[2] as [$t, $off]) {
                    $checked++;
                    if (! isset($declared[$t]) && ! MigrationScanner::createsRetiredTableBeforeItsDrop($t, $file)) {
                        $f[] = $this->at($dir, 'Database/Migrations/' . basename($file), $src, $off, "the migration creates the table '{$t}' and slots.data.tables does not list it (removing the feature would leave it behind)");
                    }
                }
            }
        }
        $put('tables', $checked, $f);
        $ev = [];
        $hasEvents = false;
        foreach ($this->files($dir) as [$rel]) {
            if (str_starts_with($rel, 'Events/')) {
                $hasEvents = true;
            }
        }
        if ($hasEvents && empty($slots['events'])) {
            $ev[] = ['file' => "Modules/{$dir}/Events", 'line' => 0, 'message' => 'the module has event classes and slots.events lists none'];
        }
        $put('events', $hasEvents ? 1 : 0, $ev);
    }

    /**
     * A real file upload: reading an uploaded file off the request, storing/moving the result of file(...), naming UploadedFile,
     * or writing through Storage. A plain `$service->store()` is not an upload.
     */
    private const UPLOAD_PATTERN = '/(?:\$(?!this\b)\w+|request\(\)|\bRequest)(?:->|::)(?:file|allFiles)\(|->file\([^)]*\)\s*->(?:store|storeAs|storePublicly|storePubliclyAs|move)\(|\bUploadedFile\b|\bStorage::(?:disk\([^)]*\)\s*->)?(?:put|putFile|putFileAs|writeStream|putStream)\(/i';

    /**
     * The settings keys the feature's code marks as secrets (SettingsGuard::secrets('x', [...]), a third-party panel field with 'secret' => true) must be
     * named in slots.data.secrets.settings: that list is the one the vault, the logs and the flash read, so a key marked only in the code is stored in clear text.
     */
    private function secretsItem(callable $put, array $slots, string $dir): void
    {
        $declared = array_map('strtolower', array_filter((array) ($slots['data']['secrets']['settings'] ?? []), 'is_string'));
        $used = [];
        foreach ($this->files($dir) as [$rel, $src]) {
            if (preg_match_all('/SettingsGuard::secrets\(\s*[^,]+,\s*\[([^\]]*)\]/s', $src, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as [$list, $off]) {
                    if (preg_match_all('/[\x27"]([A-Za-z0-9_.\-]+)[\x27"]/', $list, $keys)) {
                        foreach ($keys[1] as $k) {
                            $used[strtolower($k)] ??= [$rel, $src, $off];
                        }
                    }
                }
            }
            if (preg_match_all('/[\x27"]secret[\x27"]\s*=>\s*true/', $src, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [, $off]) {
                    $before = substr($src, max(0, $off - 400), min($off, 400));
                    if (preg_match_all('/[\x27"]key[\x27"]\s*=>\s*[\x27"]([A-Za-z0-9_.\-]+)[\x27"]/', $before, $k) && $k[1] !== []) {
                        $used[strtolower(end($k[1]))] ??= [$rel, $src, $off];
                    }
                }
            }
        }
        $f = [];
        foreach ($used as $key => [$rel, $src, $off]) {
            if (! in_array($key, $declared, true)) {
                $f[] = $this->at($dir, $rel, $src, $off, "'{$key}' is marked as a secret here and slots.data.secrets.settings does not list it (the vault encrypts only what the manifest declares)");
            }
        }
        $put('secrets', count($used) + count($declared), $f);
    }

    private function codeItems(callable $put, array $slots, string $dir): void
    {
        $files = [];
        $up = [];
        $upChecked = 0;
        $logs = [];
        $logChecked = 0;
        $channels = $this->logChannels();
        foreach ($this->files($dir) as [$rel, $src]) {
            if (str_starts_with($rel, 'Database/')) {
                continue;
            }
            if (empty($slots['data']['upload_scopes']) && preg_match_all(self::UPLOAD_PATTERN, $src, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[0] as [, $off]) {
                    $upChecked++;
                    $up[] = $this->at($dir, $rel, $src, $off, 'the code stores a file and the feature declares no slots.data.upload_scopes');
                    break;
                }
            }
            if (preg_match_all('/Log::channel\(\s*([\'"])([A-Za-z0-9_]+)\1/', $src, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[2] as [$ch, $off]) {
                    $logChecked++;
                    if ($channels !== [] && ! isset($channels[$ch])) {
                        $logs[] = $this->at($dir, $rel, $src, $off, "the log channel '{$ch}' is not in config/logging.php");
                    }
                }
            }
        }
        $put('uploads', $upChecked, $up);
        $put('logs', $logChecked, $logs);

        foreach ((array) ($slots['panel_screens'] ?? []) as $s) {
            $c = is_array($s) ? (string) ($s['controller'] ?? '') : '';
            if ($c !== '' && ($ctlFile = $this->controllerFile($c)) !== null && ! is_file($ctlFile)) {
                $files[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $this->jsonLine($dir, '"' . ($s['id'] ?? '') . '"'), 'message' => "the screen controller {$c} has no file"];
            }
        }
        $sched = [];
        $schedChecked = 0;
        $all = null;
        foreach ((array) ($slots['schedules'] ?? []) as $s) {
            $cmd = is_array($s) ? ($s['command'] ?? null) : null;
            if (! is_string($cmd)) {
                continue;
            }
            $schedChecked++;
            $all ??= $this->commandSignatures($dir);
            if (! isset($all[$cmd])) {
                $files[] = ['file' => "Modules/{$dir}/feature.json", 'line' => $this->jsonLine($dir, '"' . $cmd . '"'), 'message' => "the scheduled command '{$cmd}' has no class with that signature"];
            }
        }
        $declaredCmds = [];
        foreach ((array) ($slots['schedules'] ?? []) as $s) {
            if (is_array($s) && is_string($s['command'] ?? null)) {
                $declaredCmds[explode(' ', $s['command'])[0]] = true;
            }
        }
        foreach ($this->files($dir) as [$rel, $src]) {
            if (str_starts_with($rel, 'Providers/') && preg_match_all('/->command\(\s*([\'"])([A-Za-z0-9_:.-]+)/', $src, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[2] as [$c, $off]) {
                    $schedChecked++;
                    if (! isset($declaredCmds[$c])) {
                        $sched[] = $this->at($dir, $rel, $src, $off, "the provider schedules '{$c}' and slots.schedules does not list it");
                    }
                }
            }
        }
        $put('schedules', $schedChecked, $sched);
        $put('files', max(count((array) ($slots['panel_screens'] ?? [])) + count((array) ($slots['schedules'] ?? [])), 0), $files);
    }

    /** code that talks to the realtime channel (Pusher) while feature.json does not say requires_services: ["pusher"] */
    private const PUSHER_PATTERN = '/\\b(RealtimeGate|RealtimeWatchlist)\\b|App\\\\Events\\\\(Ticker|UserStatus|Realtime\\\\)|ShouldBroadcast(Now)?\\b|(Private|Presence)Channel\\b|Broadcast::channel\\(/';

    private function servicesItem(callable $put, array $m, string $dir): void
    {
        $declared = is_array($m['requires_services'] ?? null) ? array_values(array_filter($m['requires_services'], 'is_string')) : [];
        if (in_array('pusher', $declared, true)) {
            $put('services', count($declared), []);

            return;
        }
        $gaps = [];
        $checked = 0;
        foreach ($this->files($dir) as [$rel, $src]) {
            if (preg_match(self::PUSHER_PATTERN, $src, $mm, PREG_OFFSET_CAPTURE)) {
                $checked++;
                $gaps[] = $this->at($dir, $rel, $src, $mm[0][1], 'the code uses the realtime channel (Pusher) and feature.json does not list "pusher" in requires_services');
            }
        }
        $put('services', $checked, $gaps);
    }

    /**
     * Modules/<Dir>/composer.json `require` against the root composer.lock (the merge plugin includes the module's file, the lock is what a
     * build installs): a package the lock does not list is a "Class not found" on the buyer's server. Each finding is the file and the line.
     */
    private function packagesItem(callable $put, string $dir): void
    {
        $required = \App\Features\FeaturePackages::required("{$this->modulesPath}/{$dir}");
        $lock = $this->basePath !== null ? $this->basePath . '/composer.lock' : null;
        $missing = $lock !== null ? \App\Features\FeaturePackages::missingFromLock("{$this->modulesPath}/{$dir}", $lock) : [];
        $put('packages', count($required), array_map(
            static fn (array $r) => ['file' => "Modules/{$dir}/composer.json", 'line' => $r['line'], 'message' => \App\Features\FeaturePackages::lockMessage($r['package'], $r['constraint'])],
            $missing,
        ));
    }

    /** the panel side: App\Admin\Support\KitViolations::scan(moduleDir) = list of {file,line,message}, files only */
    private function uiKitItem(callable $put, string $dir): void
    {
        $f = [];
        foreach (\App\Admin\Support\KitViolations::scan("{$this->modulesPath}/{$dir}") as $v) {
            $f[] = ['file' => 'Modules/' . $dir . '/' . ltrim((string) $v['file'], '/'), 'line' => (int) ($v['line'] ?? 0), 'message' => (string) $v['message']];
        }
        $put('ui_kit', 1, $f);
    }

    /**
     * The app side is checked where the feature is signed (ReleaseSigner + AppKitGuard). Here it is only a report, and only when
     * an app checkout is given (feature:contract --app-repo=<path>): without one the item stays `na`.
     */
    private function appKitItem(callable $put, string $slug): void
    {
        if ($this->appRepo === null) {
            return;
        }
        $f = [];
        try {
            $r = AppKitGuard::answer($this->appRepo, $slug);
            if (! $r['covered']) {
                $f[] = ['file' => '(app) tools/ui_kit_guard.py', 'line' => 0, 'message' => "no mapping for '{$slug}' in BACKEND_SLUGS"];
            }
            foreach ($r['violations'] as $v) {
                $f[] = ['file' => '(app) ' . (string) ($v['file'] ?? ''), 'line' => (int) ($v['line'] ?? 0), 'message' => (string) ($v['message'] ?? '')];
            }
        } catch (ReleaseRefused $e) {
            $f[] = ['file' => '(app) ' . $this->appRepo, 'line' => 0, 'message' => $e->getMessage()];
        }
        $put('ui_kit_app', 1, $f);
    }

    // ------------------------------------------------------------------ helpers

    /** @return list<array{0:string,1:string}> [path inside the module, source] of the PHP files */
    private function files(string $dir, bool $withTests = false): array
    {
        $key = $dir . ($withTests ? '|t' : '');
        if (isset($this->files[$key])) {
            return $this->files[$key];
        }
        $root = "{$this->modulesPath}/{$dir}";
        $out = [];
        if (is_dir($root)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $p = str_replace('\\', '/', $f->getPathname());
                if ($f->getExtension() !== 'php' || preg_match('#/(vendor|node_modules|market)/#', $p)) {
                    continue;
                }
                $rel = substr($p, strlen(str_replace('\\', '/', $root)) + 1);
                if (! $withTests && str_starts_with($rel, 'Tests/')) {
                    continue;
                }
                $out[] = [$rel, (string) file_get_contents($f->getPathname())];
            }
        }
        sort($out);

        return $this->files[$key] = $out;
    }

    private function at(string $dir, string $rel, string $src, int $offset, string $message): array
    {
        return ['file' => "Modules/{$dir}/{$rel}", 'line' => substr_count(substr($src, 0, $offset), "\n") + 1, 'message' => $message];
    }

    private function jsonLine(string $dir, string $needle): int
    {
        $src = (string) @file_get_contents("{$this->modulesPath}/{$dir}/feature.json");
        $pos = strpos($src, $needle);

        return $pos === false ? 0 : substr_count(substr($src, 0, $pos), "\n") + 1;
    }

    /** @return list<string> the namespaces a module's words are asked for with */
    private function aliases(string $dir, string $slug): array
    {
        $a = [strtolower($dir), $slug];
        $mj = json_decode((string) @file_get_contents("{$this->modulesPath}/{$dir}/module.json"), true);
        if (is_array($mj) && is_string($mj['alias'] ?? null)) {
            $a[] = $mj['alias'];
        }

        return array_values(array_unique($a));
    }

    private function moduleOfNamespace(string $ns): ?string
    {
        foreach ($this->dirs() as $d) {
            $m = json_decode((string) @file_get_contents("{$this->modulesPath}/{$d}/feature.json"), true);
            if (in_array($ns, $this->aliases($d, is_array($m) && is_string($m['slug'] ?? null) ? $m['slug'] : $d), true)) {
                return $d;
            }
        }

        return null;
    }

    private function hasKey(string $dir, string $lang, string $key): bool
    {
        $group = explode('.', $key, 2)[0];
        $rest = explode('.', $key, 2)[1] ?? null;
        $file = "{$this->modulesPath}/{$dir}/Resources/lang/{$lang}/{$group}.php";
        if ($rest !== null && is_file($file)) {
            $arr = (static fn () => include $file)();
            if (is_array($arr) && Arr::has($arr, $rest)) {
                return true;
            }
        }
        $json = json_decode((string) @file_get_contents("{$this->modulesPath}/{$dir}/Resources/lang/{$lang}.json"), true);

        return is_array($json) && isset($json[$key]);
    }

    private function controllerFile(string $class): ?string
    {
        if (! preg_match('/^Modules\\\\([A-Za-z0-9_]+)\\\\(.+)$/', $class, $x)) {
            return null;
        }

        return "{$this->modulesPath}/{$x[1]}/" . str_replace('\\', '/', $x[2]) . '.php';
    }

    /** @return array<string,true> */
    private function commandSignatures(string $dir): array
    {
        $out = [];
        $srcs = array_column($this->files($dir), 1);
        $base = ($this->basePath ?? dirname($this->modulesPath)) . '/app/Console/Commands';
        foreach (glob($base . '/*.php') ?: [] as $f) {
            $srcs[] = (string) file_get_contents($f);
        }
        foreach ($srcs as $s) {
            if (preg_match_all('/\$signature\s*=\s*([\'"])([A-Za-z0-9_:.-]+)/', $s, $mm)) {
                foreach ($mm[2] as $sig) {
                    $out[$sig] = true;
                }
            }
        }

        return $out;
    }

    /** @return array<string,true> events the base catalogue knows */
    private function baseEvents(): array
    {
        if ($this->baseCache !== null && isset($this->baseCache['events'])) {
            return $this->baseCache['events'];
        }
        $out = [];
        try {
            foreach (['user', 'admin'] as $aud) {
                foreach (\App\Services\Notifications\NotificationCatalog::keys($aud) as $k) {
                    $out[(string) $k] = true;
                }
            }
        } catch (\Throwable) {
        }
        $src = (string) @file_get_contents(($this->basePath ?? dirname($this->modulesPath)) . '/app/Services/Notifications/NotificationTypes.php');
        if (preg_match_all('/register\(\s*[\'"]([a-z][a-z0-9_.]*)[\'"]/', $src, $mm)) {
            foreach ($mm[1] as $k) {
                $out[$k] = true;
            }
        }

        return ($this->baseCache['events'] = $out);
    }

    /** @return array<string,true> permission keys the base and every manifest declare */
    private function basePermissions(): array
    {
        if (isset($this->baseCache['perms'])) {
            return $this->baseCache['perms'];
        }
        $out = [];
        $base = $this->basePath ?? dirname($this->modulesPath);
        foreach (glob($base . '/database/seeders/*.php') ?: [] as $f) {
            if (preg_match_all('/[\'"]([a-z]+(?:-[a-z0-9]+)+)[\'"]/', (string) file_get_contents($f), $mm)) {
                foreach ($mm[1] as $k) {
                    $out[$k] = true;
                }
            }
        }
        foreach ($this->dirs() as $d) {
            $m = json_decode((string) @file_get_contents("{$this->modulesPath}/{$d}/feature.json"), true);
            foreach ((array) ($m['slots']['panel_permissions'] ?? []) as $p) {
                $k = is_array($p) ? ($p['key'] ?? $p['id'] ?? null) : null;
                if (is_string($k)) {
                    $out[$k] = true;
                }
            }
        }

        return $this->baseCache['perms'] = $out;
    }

    /** @return array<string,true> */
    private function logChannels(): array
    {
        $src = (string) @file_get_contents(($this->basePath ?? dirname($this->modulesPath)) . '/config/logging.php');
        $out = [];
        if ($src !== '' && preg_match('/[\'"]channels[\'"]\s*=>\s*\[(.*)$/s', $src, $m) && preg_match_all('/^\s{8}[\'"]([A-Za-z0-9_]+)[\'"]\s*=>\s*\[/m', $m[1], $mm)) {
            foreach ($mm[1] as $c) {
                $out[$c] = true;
            }
        }

        return $out;
    }
}
