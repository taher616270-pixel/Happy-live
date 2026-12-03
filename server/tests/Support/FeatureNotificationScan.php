<?php

namespace Tests\Support;

/**
 * What a feature must hand to the base for its notifications and its panel permissions to show up where the owner looks (the notification
 * settings, the notification templates page, the permissions page), read from the files of Modules/ (no database, no boot).
 *
 *  - rawSends():          the functions that push or inbox-write to a user WITHOUT the registry (Common::sendOfficialMessage, Common::send_firebase_notification,
 *                         CustomNotification::sendTranslated / sendNotificationWithImage, the Firebase jobs): no type in the user's settings, no template for the admin.
 *  - typeLabelGaps():     a notification type a feature registers whose name or description has no English or Arabic text, so the screen shows `notification_types.x`.
 *  - typelessUserEvents(): a user event of slots.notification_types with no `type`: the user cannot switch it off.
 *  - permissionNameGaps(): a panel permission whose name is not a translation key that resolves in both languages (nor a name + name_ar pair).
 *  - ungatedControllers(): a panel controller with neither a declared `browse-<permission_name>` nor a declared permission it checks.
 *
 * The scans are by TOKENS (comments and strings never count). The numbers live in tests/baselines/feature-notifications-permissions.json and only go down.
 */
final class FeatureNotificationScan
{
    private const RAW_METHODS = ['sendOfficialMessage', 'send_firebase_notification', 'sendNotificationWithImage', 'sendTranslated'];

    /** called on an object: `$user->notify(...)` (a Laravel notification) */
    private const RAW_OBJECT_METHODS = ['notify', 'notifyNow'];

    private const RAW_JOB_PREFIXES = ['SendFirebaseNotification', 'SendNotificationToAllFollowers', 'SendPushToTokenJob', 'SendCustomOfficialMessage', 'OfficialMessageJob'];

    /** class => the static calls that reach a user (an inbox row written by hand, a country notification, Laravel mail and notifications) */
    private const RAW_STATIC = [
        'UserOfficialMessage' => ['insert', 'create', 'insertGetId', 'firstOrCreate', 'updateOrCreate', 'forceCreate'],
        'CountryNotification' => ['insert', 'create', 'insertGetId', 'firstOrCreate', 'updateOrCreate', 'forceCreate'],
        'Notification' => ['route', 'send', 'sendNow'],
        'Mail' => ['*'],
    ];

    private const KEY = '/^(?:[A-Za-z0-9_-]+::)?[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)+$/';

    /** @return list<string> module folders that have a feature.json */
    public static function modules(string $root): array
    {
        $out = [];
        foreach (glob($root . '/Modules/*/feature.json') ?: [] as $f) {
            $out[] = basename(dirname($f));
        }
        sort($out, SORT_STRING);

        return $out;
    }

    /** @return array<string,mixed> */
    public static function manifest(string $root, string $module): array
    {
        $m = json_decode((string) @file_get_contents("{$root}/Modules/{$module}/feature.json"), true);

        return is_array($m) ? $m : [];
    }

    /** @return array<string,int> enclosing named function (`-` outside one, `(class)` for a Notification class) => how many raw sends it makes */
    public static function rawSendFunctions(string $code): array
    {
        $tokens = array_values(array_filter(token_get_all($code), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $n = count($tokens);
        $stack = [];
        $depth = 0;
        $pending = null;
        $found = [];
        $rawVars = [];
        $hit = function () use (&$found, &$stack): void {
            $k = $stack === [] ? '-' : $stack[array_key_last($stack)][0];
            $found[$k] = ($found[$k] ?? 0) + 1;
        };
        for ($i = 0; $i < $n; $i++) {
            $t = $tokens[$i];
            if ($t === '{') {
                $depth++;
                if ($pending !== null) {
                    $stack[] = [$pending, $depth];
                    $pending = null;
                }
                continue;
            }
            if ($t === '}') {
                if ($stack !== [] && $stack[array_key_last($stack)][1] === $depth) {
                    array_pop($stack);
                }
                $depth--;
                continue;
            }
            if ($t === ';' && $pending !== null) {
                $pending = null;
                continue;
            }
            if (! is_array($t)) {
                continue;
            }
            if ($t[0] === T_CURLY_OPEN || $t[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;
                continue;
            }
            $prev = $tokens[$i - 1] ?? null;
            $next = $tokens[$i + 1] ?? null;
            if ($t[0] === T_FUNCTION) {
                $j = $i + 1;
                if (($tokens[$j] ?? null) === '&') {
                    $j++;
                }
                $name = $tokens[$j] ?? null;
                if (is_array($name) && $name[0] === T_STRING) {
                    $pending = $name[1];
                }
                continue;
            }
            if ($t[0] === T_EXTENDS) {
                if (is_array($next) && in_array($next[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) && self::shortName($next[1]) === 'Notification') {
                    $found['(class)'] = ($found['(class)'] ?? 0) + 1;
                }
                continue;
            }
            if ($t[0] === T_CONSTANT_ENCAPSED_STRING) {
                $isRaw = self::rawString(str_replace(chr(92) . chr(92), chr(92), substr($t[1], 1, -1)));
                if ($isRaw && $prev === '=' && is_array($tokens[$i - 2] ?? null) && $tokens[$i - 2][0] === T_VARIABLE) {
                    $rawVars[$tokens[$i - 2][1]] = true;
                } elseif ($isRaw && ! (is_array($next) && $next[0] === T_DOUBLE_ARROW)) {
                    $hit();
                }
                continue;
            }
            if ($t[0] === T_VARIABLE) {
                $nameTok = $tokens[$i + 2] ?? null;
                if ($next === '=' && is_array($nameTok) && in_array($nameTok[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
                    && is_array($tokens[$i + 3] ?? null) && $tokens[$i + 3][0] === T_DOUBLE_COLON && is_array($tokens[$i + 4] ?? null) && $tokens[$i + 4][0] === T_CLASS) {
                    if (self::isRawJob(self::shortName($nameTok[1]))) {
                        $rawVars[$t[1]] = true;
                    }
                    $i += 4;
                } elseif (isset($rawVars[$t[1]]) && $next !== '=') {
                    $hit();
                }
                continue;
            }
            if (! in_array($t[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }
            $short = self::shortName($t[1]);
            $afterColons = is_array($next) && $next[0] === T_DOUBLE_COLON;
            $method = $afterColons && is_array($tokens[$i + 2] ?? null) && $tokens[$i + 2][0] === T_STRING ? $tokens[$i + 2][1] : null;
            $isRaw = $t[0] === T_STRING && $next === '(' && ! (is_array($prev) && in_array($prev[0], [T_FUNCTION, T_CLASS], true))
                && (in_array($t[1], self::RAW_METHODS, true) || (is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true) && in_array($t[1], self::RAW_OBJECT_METHODS, true)));
            if (! $isRaw && self::isRawJob($short) && (($afterColons && $method !== null && strtolower($method) !== 'class') || (is_array($prev) && $prev[0] === T_NEW))) {
                $isRaw = true;
            }
            if (! $isRaw && $method !== null && isset(self::RAW_STATIC[$short]) && (self::RAW_STATIC[$short] === ['*'] || in_array($method, self::RAW_STATIC[$short], true))) {
                $isRaw = true;
            }
            if ($isRaw) {
                $hit();
            }
        }
        ksort($found, SORT_STRING);

        return $found;
    }

    private static function shortName(string $name): string
    {
        return ($cut = strrpos($name, chr(92))) === false ? $name : substr($name, $cut + 1);
    }

    private static function isRawJob(string $short): bool
    {
        foreach (self::RAW_JOB_PREFIXES as $prefix) {
            if (str_starts_with($short, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** a string that is itself a raw send used as a callable: 'sendOfficialMessage', 'Common::sendOfficialMessage', 'App\Jobs\SendFirebaseNotificationJob' */
    private static function rawString(string $v): bool
    {
        if (in_array($v, self::RAW_METHODS, true)) {
            return true;
        }
        if (preg_match('/^[A-Za-z0-9_' . preg_quote(chr(92), '/') . ']+::(\w+)$/', $v, $m) === 1) {
            $cls = self::shortName(substr($v, 0, strpos($v, '::')));

            return in_array($m[1], self::RAW_METHODS, true) || (isset(self::RAW_STATIC[$cls]) && (self::RAW_STATIC[$cls] === ['*'] || in_array($m[1], self::RAW_STATIC[$cls], true)));
        }

        return preg_match('/^[A-Za-z0-9_' . preg_quote(chr(92), '/') . ']+$/', $v) === 1 && self::isRawJob(self::shortName($v));
    }

    /** @return array<string,array<string,int>> module => [`Modules/X/path.php::function` => number of raw sends in it] */
    public static function rawSends(string $root): array
    {
        $out = [];
        foreach (self::modules($root) as $module) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/Modules/{$module}", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
                if (preg_match('#/(Tests|Database|deploy|node_modules)/#', $path)) {
                    continue;
                }
                foreach (self::rawSendFunctions((string) file_get_contents($file->getPathname())) as $fn => $count) {
                    $out[$module]["{$path}::{$fn}"] = $count;
                }
            }
            if (isset($out[$module])) {
                ksort($out[$module], SORT_STRING);
            }
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /** @return array<string,array<string,string>> module => [label key => `en`, `ar` or `en+ar` (the languages that miss it, name or description)] */
    public static function typeLabelGaps(string $root): array
    {
        $base = ['en' => self::json("{$root}/resources/lang/en.json"), 'ar' => self::json("{$root}/resources/lang/ar.json")];
        $gaps = [];
        $check = function (string $module, string $label) use ($root, $base, &$gaps): void {
            $lang = ['en' => self::json("{$root}/Modules/{$module}/Resources/lang/en.json"), 'ar' => self::json("{$root}/Modules/{$module}/Resources/lang/ar.json")];
            $missing = [];
            foreach (['en', 'ar'] as $l) {
                foreach ([$label, $label . '.description'] as $k) {
                    $v = $lang[$l][$k] ?? $base[$l][$k] ?? '';
                    if (! is_string($v) || $v === '') {
                        $missing[$l] = true;
                    }
                }
            }
            if ($missing !== []) {
                $gaps[$module][$label] = implode('+', array_keys($missing));
            }
        };
        foreach (self::modules($root) as $module) {
            $m = self::manifest($root, $module);
            foreach ((array) ($m['slots']['notification_types'] ?? []) as $e) {
                if (! is_array($e) || ! is_string($e['key'] ?? null)) {
                    continue;
                }
                if (($e['audience'] ?? 'user') === 'admin') {
                    $key = (string) ($e['type'] ?? $e['panel_type'] ?? $e['key']);
                    $check($module, 'notification_types.admin_' . str_replace('.', '_', $key));
                } elseif (is_string($e['type'] ?? null)) {
                    $check($module, 'notification_types.' . str_replace('.', '_', $e['type']));
                }
            }
            foreach (self::providerLabels($root, $module) as $label) {
                $check($module, $label);
            }
        }
        ksort($gaps, SORT_STRING);
        foreach ($gaps as &$labels) {
            ksort($labels, SORT_STRING);
        }
        unset($labels);

        return $gaps;
    }

    /** @return list<string> the label keys a provider hands to NotificationTypes::register (a literal, or a prefix joined with the key of the array the loop walks) */
    public static function providerLabels(string $root, string $module): array
    {
        $out = [];
        foreach (glob("{$root}/Modules/{$module}/Providers/*.php") ?: [] as $file) {
            $code = (string) file_get_contents($file);
            if (! str_contains($code, 'NotificationTypes::register(')) {
                continue;
            }
            if (preg_match_all('/NotificationTypes::register\(\s*[^,]+,\s*([\'"])(notification_types\.[A-Za-z0-9_.]+)\1\s*(\.\s*\$(\w+))?/', $code, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    if (($m[3] ?? '') === '') {
                        $out[] = $m[2];
                        continue;
                    }
                    if (preg_match('/foreach\s*\(\s*\[(.*?)\]\s+as\s+\$' . preg_quote($m[4], '/') . '\s*=>/s', $code, $loop) && preg_match_all('/[\'"]([A-Za-z0-9_]+)[\'"]\s*=>/', $loop[1], $keys)) {
                        foreach ($keys[1] as $k) {
                            $out[] = $m[2] . $k;
                        }
                    } else {
                        $out[] = $m[2] . '*';
                    }
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** @return array<string,list<string>> module => keys of the user events that have no `type` */
    public static function typelessUserEvents(string $root): array
    {
        $out = [];
        foreach (self::modules($root) as $module) {
            foreach ((array) (self::manifest($root, $module)['slots']['notification_types'] ?? []) as $e) {
                if (is_array($e) && is_string($e['key'] ?? null) && ($e['audience'] ?? 'user') === 'user' && empty($e['type'])) {
                    $out[$module][] = $e['key'];
                }
            }
            if (isset($out[$module])) {
                sort($out[$module], SORT_STRING);
            }
        }

        return $out;
    }

    /** @return array{names: array<string,list<string>>, legacy: array<string,int>} module => permission keys without a translated name (not legacy), and module => how many legacy ones carry no name */
    public static function permissionNameGaps(string $root): array
    {
        $names = [];
        $legacy = [];
        foreach (self::modules($root) as $module) {
            foreach ((array) (self::manifest($root, $module)['slots']['panel_permissions'] ?? []) as $p) {
                if (! is_array($p) || ! is_string($p['key'] ?? null)) {
                    continue;
                }
                $name = $p['name'] ?? null;
                $isLegacy = ! empty($p['legacy']);
                if ($name === null) {
                    if ($isLegacy) {
                        $legacy[$module] = ($legacy[$module] ?? 0) + 1;
                    } else {
                        $names[$module][] = $p['key'];
                    }
                } elseif (is_string($name) && preg_match(self::KEY, $name) === 1 && ! str_contains($name, ' ')) {
                    // the installer stores the English TEXT of the key as the permission's `name`, and the role screen shows __(name): the Arabic
                    // panel finds that text in an ar.json (the feature's or the base's), not in the key's own ar file
                    $text = self::keyText($root, $module, $name, 'en');
                    if (! self::keyResolves($root, $module, $name) || ! self::arabicJsonHas($root, $module, (string) $text)) {
                        $names[$module][] = $p['key'];
                    }
                } elseif (($p['name_ar'] ?? null) === null) {
                    $names[$module][] = $p['key'];
                }
            }
            if (isset($names[$module])) {
                sort($names[$module], SORT_STRING);
            }
        }
        ksort($names, SORT_STRING);
        ksort($legacy, SORT_STRING);

        return ['names' => $names, 'legacy' => $legacy];
    }

    /** @return array<string,list<string>> module => `Modules/X/path.php` of its panel controllers (MainController / AdminController) with no gate */
    public static function ungatedControllers(string $root): array
    {
        $declared = [];
        $menuGated = [];
        foreach (self::modules($root) as $module) {
            $m = self::manifest($root, $module);
            foreach ((array) ($m['slots']['panel_permissions'] ?? []) as $p) {
                if (is_array($p) && is_string($p['key'] ?? null)) {
                    $declared[$p['key']] = true;
                }
            }
        }
        foreach (self::modules($root) as $module) {
            // FeatureRegistrations::writeGate('slug', 'name', ['Group', ['browse', 'create'], ['admin']]) registers <verb>-<name>
            foreach (glob("{$root}/Modules/{$module}/Providers/*.php") ?: [] as $f) {
                if (preg_match_all('/writeGate\(\s*[^,]+,\s*[\'"]([\w.-]+)[\'"]\s*,\s*\[[^\[\]]*?\[([^\]]*)\]/s', (string) file_get_contents($f), $mm, PREG_SET_ORDER)) {
                    foreach ($mm as $m) {
                        if (preg_match_all('/[\'"](\w+)[\'"]/', $m[2], $verbs)) {
                            foreach ($verbs[1] as $verb) {
                                $declared[$verb . '-' . $m[1]] = true;
                            }
                        }
                    }
                }
            }
        }
        foreach (glob($root . '/database/seeders/*.php') ?: [] as $f) {
            if (preg_match_all('/[\'"]([a-z]+(?:-[a-z0-9_]+)+)[\'"]/', (string) file_get_contents($f), $mm)) {
                foreach ($mm[1] as $k) {
                    $declared[$k] = true;
                }
            }
        }
        foreach (self::modules($root) as $module) {
            $slots = self::manifest($root, $module)['slots'] ?? [];
            $screens = [];
            foreach ((array) ($slots['panel_screens'] ?? []) as $s) {
                if (is_array($s)) {
                    $screens[(string) ($s['id'] ?? '')] = ['path' => ltrim((string) ($s['path'] ?? ''), '/'), 'controller' => (string) ($s['controller'] ?? '')];
                }
            }
            $leaves = [];
            $walk = function (array $nodes) use (&$walk, &$leaves): void {
                foreach ($nodes as $n) {
                    if (! is_array($n)) {
                        continue;
                    }
                    if (! empty($n['children']) && is_array($n['children'])) {
                        $walk($n['children']);
                    } else {
                        $leaves[] = $n;
                    }
                }
            };
            $walk((array) ($slots['panel_menu'] ?? []));
            foreach ($screens as $id => $s) {
                foreach ($leaves as $n) {
                    if (($n['screen'] ?? null) === $id || ltrim((string) ($n['uri'] ?? ''), '/') === $s['path'] && $s['path'] !== '') {
                        if (! empty($n['permission']) && isset($declared[$n['permission']])) {
                            $menuGated[$s['controller']] = true;
                        }
                    }
                }
            }
        }

        $out = [];
        foreach (self::modules($root) as $module) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/Modules/{$module}", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
                if (! preg_match('#Controller\w*\.php$#', $path) || preg_match('#/(Tests|Database|deploy)/#', $path)) {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                if (! preg_match('/class\s+(\w+)\s+extends\s+(\S*?)(MainController|AdminController)\b/', $code, $c) || preg_match('/\babstract\s+class\b/', $code)) {
                    continue;
                }
                $pn = preg_match('/\$permission_name\s*=\s*([\'"])([^\'"]*)\1/', $code, $z) ? $z[2] : '';
                if ($pn !== '' && (isset($declared['browse-' . $pn]) || isset($declared['show-' . $pn]))) {
                    continue;
                }
                $refs = false;
                if (preg_match_all('/[\'"]([A-Za-z0-9_.-]+)[\'"]/', $code, $mm)) {
                    foreach (array_unique($mm[1]) as $s) {
                        if ($s !== $pn && (str_contains($s, '-') || str_contains($s, '.')) && isset($declared[$s])) {
                            $refs = true;
                            break;
                        }
                    }
                }
                if ($refs || self::checksADeclaredPermission($code, $pn, array_keys($declared))) {
                    continue;
                }
                $out[$module][] = $path . ($menuGated !== [] && self::inMenuGated($menuGated, $c[1]) ? '#menu-only' : '');
            }
            if (isset($out[$module])) {
                sort($out[$module], SORT_STRING);
            }
        }

        return $out;
    }

    /**
     * Does the controller call Permission::check / ->can / ->cannot with a name built from pieces (`'browse-' . 'x'`, `'custom_pages.' . $verb`,
     * `'create-' . $this->permission_name`, `self::slug($verb)` whose body is a concatenation) that one declared permission fits?
     * A variable is any text; at least 3 literal characters must be there, so `$verb` alone fits nothing.
     *
     * @param  list<string>  $declared
     */
    private static function checksADeclaredPermission(string $code, string $pn, array $declared): bool
    {
        $tokens = self::clean($code);
        $n = count($tokens);
        for ($i = 1; $i < $n - 1; $i++) {
            $t = $tokens[$i];
            if (! is_array($t) || $t[0] !== T_STRING || $tokens[$i + 1] !== '(') {
                continue;
            }
            $prev = $tokens[$i - 1];
            $viaArrow = is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true);
            $isCheck = ($t[1] === 'check' && is_array($prev) && $prev[0] === T_DOUBLE_COLON && is_array($tokens[$i - 2] ?? null) && self::shortName($tokens[$i - 2][1]) === 'Permission')
                || ($viaArrow && in_array($t[1], ['can', 'cannot'], true));
            if (! $isCheck) {
                continue;
            }
            $depth = 0;
            $j = $i + 2;
            $arg = [];
            for (; $j < $n; $j++) {
                $x = $tokens[$j];
                if ($x === '(' || $x === '[') {
                    $depth++;
                } elseif ($x === ')' || $x === ']') {
                    if ($depth === 0) {
                        break;
                    }
                    $depth--;
                } elseif ($x === ',' && $depth === 0) {
                    break;
                }
                $arg[] = $x;
            }
            $regex = self::partsRegex(self::parts($arg, $pn, $code));
            if ($regex === null) {
                continue;
            }
            foreach ($declared as $key) {
                if (preg_match($regex, $key) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<mixed> */
    private static function clean(string $code): array
    {
        return array_values(array_filter(token_get_all($code), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    }

    /**
     * @param  list<mixed>  $arg  the tokens of one call argument
     * @return list<array{0:string,1:bool}> pieces: [text, true] literal or ['', false] any text
     */
    private static function parts(array $arg, string $pn, string $code, int $depthGuard = 0): array
    {
        $parts = [];
        $count = count($arg);
        for ($k = 0; $k < $count; $k++) {
            $x = $arg[$k];
            if ($x === '.' || $x === '"') {
                continue;
            }
            if (is_array($x) && $x[0] === T_CONSTANT_ENCAPSED_STRING) {
                $parts[] = [stripcslashes(substr($x[1], 1, -1)), true];
            } elseif (is_array($x) && $x[0] === T_ENCAPSED_AND_WHITESPACE) {
                $parts[] = [$x[1], true];
            } elseif (is_array($x) && $x[0] === T_VARIABLE && $x[1] === '$this' && is_array($arg[$k + 1] ?? null) && $arg[$k + 1][0] === T_OBJECT_OPERATOR
                && is_array($arg[$k + 2] ?? null) && $arg[$k + 2][1] === 'permission_name' && ($arg[$k + 3] ?? null) !== '(') {
                $parts[] = $pn !== '' ? [$pn, true] : ['', false];
                $k += 2;
            } elseif (is_array($x) && $x[0] === T_STRING && in_array($x[1], ['self', 'static'], true) && is_array($arg[$k + 1] ?? null) && $arg[$k + 1][0] === T_DOUBLE_COLON
                && is_array($arg[$k + 2] ?? null) && $arg[$k + 2][0] === T_STRING && ($arg[$k + 3] ?? null) === '(') {
                $body = $depthGuard < 2 && preg_match('/function\s+' . preg_quote($arg[$k + 2][1], '/') . '\s*\([^)]*\)\s*(?::\s*[\w?]+)?\s*\{\s*return\s+(.*?);\s*\}/s', $code, $m) === 1
                    ? self::parts(array_slice(self::clean('<?php ' . $m[1] . ';'), 1, -1), $pn, $code, $depthGuard + 1)
                    : [['', false]];
                $parts = array_merge($parts, $body);
                $level = 0;
                for ($k += 3; $k < $count; $k++) {
                    if ($arg[$k] === '(') {
                        $level++;
                    } elseif ($arg[$k] === ')' && --$level === 0) {
                        break;
                    }
                }
            } else {
                $parts[] = ['', false];
            }
        }

        return $parts;
    }

    /** @param  list<array{0:string,1:bool}>  $parts */
    private static function partsRegex(array $parts): ?string
    {
        $literal = 0;
        $re = '';
        $lastAny = false;
        foreach ($parts as [$text, $isLiteral]) {
            if ($isLiteral) {
                $literal += strlen($text);
                $re .= preg_quote($text, '/');
                $lastAny = false;
            } elseif (! $lastAny) {
                $re .= '.+';
                $lastAny = true;
            }
        }

        return $literal >= 3 ? '/^' . $re . '$/' : null;
    }

    private static function inMenuGated(array $menuGated, string $class): bool
    {
        foreach (array_keys($menuGated) as $controller) {
            if ($controller === $class || str_ends_with($controller, '\\' . $class)) {
                return true;
            }
        }

        return false;
    }

    private static function keyResolves(string $root, string $module, string $name): bool
    {
        return self::keyText($root, $module, $name, 'en') !== null && self::keyText($root, $module, $name, 'ar') !== null;
    }

    /** the text a translation key has in one language (its own lang file, or a JSON text), null when it has none */
    private static function keyText(string $root, string $module, string $name, string $l): ?string
    {
        if (str_contains($name, '::')) {
            [, $rest] = explode('::', $name, 2);
            [$file, $key] = explode('.', $rest, 2);
            $f = "{$root}/Modules/{$module}/Resources/lang/{$l}/{$file}.php";
            if (is_file($f)) {
                $cur = include $f;
                foreach (explode('.', $key) as $seg) {
                    $cur = is_array($cur) && isset($cur[$seg]) ? $cur[$seg] : null;
                }
                if (is_string($cur) && $cur !== '') {
                    return $cur;
                }
            }
            $json = self::json("{$root}/Modules/{$module}/Resources/lang/{$l}.json")[$name] ?? null;

            return is_string($json) && $json !== '' ? $json : null;
        }
        $json = self::json("{$root}/Modules/{$module}/Resources/lang/{$l}.json")[$name] ?? self::json("{$root}/resources/lang/{$l}.json")[$name] ?? null;

        return is_string($json) && $json !== '' ? $json : null;
    }

    /** __($text) in Arabic finds a translation of $text: a JSON text of the feature or of the base, and one that is not the English itself */
    private static function arabicJsonHas(string $root, string $module, string $text): bool
    {
        if ($text === '') {
            return false;
        }
        foreach (["{$root}/Modules/{$module}/Resources/lang/ar.json", "{$root}/resources/lang/ar.json"] as $file) {
            $v = self::json($file)[$text] ?? null;
            if (is_string($v) && $v !== '' && $v !== $text) {
                return true;
            }
        }

        return false;
    }
    /** @return array<string,mixed> */
    private static function json(string $file): array
    {
        static $memo = [];
        if (! isset($memo[$file])) {
            $j = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            $memo[$file] = is_array($j) ? $j : [];
        }

        return $memo[$file];
    }
}
