<?php

declare(strict_types=1);

/**
 * What a test file needs from OTHER features, and what it says about it. A test that reads another feature's rows says so with
 * `requireFeatures('Vip')`, `needsFeatures('Vip')`, `protected array $needsFeatures = ['Vip']`, a trait that does (RequiresTheStore), or by asking the
 * module loader itself and skipping (`if (! Module::has('Badge')) { $this->markTestSkipped(...) }`), and the helper skips it when that feature is not
 * installed and open. A skip is a failure (phpunit.xml: failOnSkipped), so the file also carries the group `needs:<Module>` (#[Group('needs:Vip')] on the
 * class or on the one method, or `@group needs:Vip`), and tools/test-groups.php keeps the group out of the run (--exclude-group) before it starts, where
 * the feature is not there. tests/Unit/Testing/TestsThatNeedFeaturesCarryTheirGroupRatchetTest.php reads the files with these functions.
 *
 * What the scan names: `required` (modules it can read as literals, a constant of the same class included) and `opaque` (a skip it cannot name a
 * module for: a variable, a helper of a support file that skips for a table, a route or a view, a trait that skips). An opaque skip is covered by
 * ANY needs: group in the file, and listed by the ratchet as out of coverage until then.
 */

/** the comments of a PHP source blanked out (line breaks kept), so words in a comment are no call; the comments come back in $docs */
function test_needs_strip(string $source, ?array &$docs = null): string
{
    $docs = [];
    $out = '';
    foreach (token_get_all($source) as $t) {
        if (is_array($t) && ($t[0] === T_COMMENT || $t[0] === T_DOC_COMMENT)) {
            $docs[] = $t[1];
            $out .= preg_replace('/[^\n]/', ' ', $t[1]);
        } else {
            $out .= is_array($t) ? $t[1] : $t;
        }
    }

    return $out;
}

/** the text between the bracket at $open (its position) and the one that closes it, strings and nesting respected enough for test code; null when it never closes */
function test_needs_balanced(string $code, int $open): ?string
{
    $pairs = ['(' => ')', '[' => ']', '{' => '}'];
    $close = $pairs[$code[$open]];
    $depth = 0;
    $quote = null;
    for ($i = $open, $n = strlen($code); $i < $n; $i++) {
        $c = $code[$i];
        if ($quote !== null) {
            $c === '\\' ? $i++ : ($c === $quote ? $quote = null : null);

            continue;
        }
        if ($c === "'" || $c === '"') {
            $quote = $c;
        } elseif ($c === $code[$open]) {
            $depth++;
        } elseif ($c === $close && --$depth === 0) {
            return substr($code, $open + 1, $i - $open - 1);
        }
    }

    return null;
}

/** @return list<string> the module-like string literals of $text ('Vip', "Mall"), constants of the class ($consts) resolved */
function test_needs_names(string $text, array $consts): array
{
    $resolved = preg_replace_callback('/\b(?:self|static)::([A-Z][A-Z0-9_]*)\b/', fn ($m) => isset($consts[$m[1]]) ? "'" . implode("','", $consts[$m[1]]) . "'" : $m[0], $text);
    preg_match_all('/[\'"]([A-Z][A-Za-z0-9_]*)[\'"]/', (string) $resolved, $m);

    return $m[1];
}

/** whether $text holds something that is no literal name: a variable, a spread, an unresolved constant, a call */
function test_needs_has_unknown(string $text, array $consts): bool
{
    $text = preg_replace_callback('/\b(?:self|static)::([A-Z][A-Z0-9_]*)\b/', fn ($m) => isset($consts[$m[1]]) ? '' : $m[0], $text);
    $text = preg_replace('/([\'"])(?:\\\\.|(?!\1).)*\1/s', '', (string) $text);   // the string literals out

    return (bool) preg_match('/\$|\.\.\.|::|\w\s*\(/', $text);
}

/** @return array<string,list<string>> const NAME = 'X' | ['X','Y'] | array('X') of the source => its module-like literals */
function test_needs_consts(string $code): array
{
    $out = [];
    if (preg_match_all('/\bconst\s+([A-Z][A-Z0-9_]*)\s*=\s*([^;]+);/', $code, $m, PREG_SET_ORDER)) {
        foreach ($m as $c) {
            preg_match_all('/[\'"]([A-Z][A-Za-z0-9_]*)[\'"]/', $c[2], $names);
            $out[$c[1]] = $names[1];
        }
    }

    return $out;
}

/** @return list<string> the modules a body asks the module loader about with a literal: Module::has('X'), Module::isEnabled('X'), Module::find('X') */
function test_needs_loader_literals(string $code): array
{
    preg_match_all('/\bModule::(?:has|isEnabled|find|findOrFail)\(\s*[\'"]([A-Z][A-Za-z0-9_]*)[\'"]/', $code, $m);

    return $m[1];
}

/** the bodies of the functions of a source, name => body text (code with comments blanked) */
function test_needs_functions(string $code): array
{
    $out = [];
    if (preg_match_all('/\bfunction\s+&?\s*(\w+)\s*\(/', $code, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($m as $f) {
            $argsOpen = $f[0][1] + strlen($f[0][0]) - 1;
            $args = test_needs_balanced($code, $argsOpen);
            if ($args === null) {
                continue;
            }
            $after = $argsOpen + strlen($args) + 2;
            if (! preg_match('/\G[^{;]*\{/', $code, $b, 0, $after)) {
                continue;   // an abstract or interface method
            }
            $body = test_needs_balanced($code, $after + strlen($b[0]) - 1);
            if ($body !== null) {
                $out[$f[1][0]] = ($out[$f[1][0]] ?? '') . "\n" . $body;
            }
        }
    }

    return $out;
}

/**
 * What the support files of the tests (tests/Support, tests/Concerns, Modules/<X>/Tests/** that are no *Test.php) do for a test that calls them.
 *
 * @return array{helpers:array<string,array{modules:list<string>,opaque:bool}>,traits:array<string,array{modules:list<string>,opaque:bool}>}
 *   helpers: a method that skips (directly, or through another helper) => the modules it names with a literal, opaque when it names none;
 *   traits: a trait whose setUp skips => the same, applied to every class that uses it
 */
function test_needs_context(string $root): array
{
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $dirs = ["{$root}/tests/Support", "{$root}/tests/Concerns"];
    foreach (glob($root . '/Modules/*/Tests', GLOB_ONLYDIR) ?: [] as $d) {
        $dirs[] = $d;
    }
    $funcs = [];
    $traits = [];
    foreach ($dirs as $dir) {
        if (! is_dir($dir)) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (! $f->isFile() || ! str_ends_with($f->getFilename(), '.php') || str_ends_with($f->getFilename(), 'Test.php')) {
                continue;
            }
            $code = test_needs_strip((string) file_get_contents($f->getPathname()));
            foreach (test_needs_functions($code) as $name => $body) {
                $funcs[$name] = ($funcs[$name] ?? '') . $body;
            }
            if (preg_match_all('/\btrait\s+(\w+)\s*\{/', $code, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($m as $t) {
                    $tb = test_needs_balanced($code, $t[0][1] + strlen($t[0][0]) - 1) ?? '';
                    foreach (test_needs_functions($tb) as $name => $body) {
                        if (str_starts_with($name, 'setUp')) {
                            $traits[$t[1][0]][] = $body;
                        }
                    }
                }
            }
        }
    }
    unset($funcs['requireFeatures'], $funcs['needsFeatures']);   // their modules are the arguments of the call
    $funcs = array_filter($funcs, fn (string $name) => ! str_starts_with($name, 'setUp') && ! str_starts_with($name, 'tearDown'), ARRAY_FILTER_USE_KEY);   // the traits' setUp are read as traits

    $skips = fn (string $body, array $known): bool => str_contains($body, 'markTestSkipped(')
        || (bool) preg_match('/\b(?:requireFeatures|needsFeatures)\s*\(/', $body)
        || (bool) preg_match('/(?:->|::)(' . implode('|', array_map('preg_quote', array_keys($known) ?: ['--'])) . ')\s*\(/', $body);

    $helpers = [];
    for ($again = true; $again;) {   // a helper that calls a helper that skips skips as well
        $again = false;
        foreach ($funcs as $name => $body) {
            if (! isset($helpers[$name]) && $skips($body, $helpers)) {
                $own = test_needs_loader_literals($body);
                preg_match_all('/\b(?:requireFeatures|needsFeatures)\s*\(([^)]*)\)/', $body, $calls);
                foreach ($calls[1] as $args) {
                    array_push($own, ...test_needs_names($args, []));
                }
                $via = [];
                foreach ($helpers as $h => $info) {
                    if (preg_match('/(?:->|::)' . preg_quote((string) $h, '/') . '\s*\(/', $body)) {
                        array_push($via, ...$info['modules']);
                    }
                }
                $modules = array_values(array_unique(array_merge($own, $via)));
                sort($modules);
                $helpers[$name] = ['modules' => $modules, 'opaque' => $modules === []];
                $again = true;
            }
        }
    }

    $outTraits = [];
    foreach ($traits as $name => $bodies) {
        $body = implode("\n", $bodies);
        if ($skips($body, $helpers)) {
            preg_match_all('/\brequireFeatures\s*\(([^)]*(?:\([^)]*\)[^)]*)*)\)/', $body, $m);
            $modules = test_needs_loader_literals($body);
            foreach ($m[1] as $args) {
                if (! str_contains($args, 'property_exists')) {
                    array_push($modules, ...test_needs_names($args, []));
                } else {
                    array_push($modules, ...test_needs_names(preg_replace('/property_exists.*$/s', '', $args), []));
                }
            }
            $modules = array_values(array_unique($modules));
            sort($modules);
            $generic = $modules === [] && ! str_contains($body, 'markTestSkipped(') && preg_match('/requireFeatures\s*\(\s*\.\.\.\s*\(?\s*property_exists/', $body);
            if (! $generic) {
                $outTraits[$name] = ['modules' => $modules, 'opaque' => $modules === []];
            }
        }
    }

    return ['helpers' => $helpers, 'traits' => $outTraits];
}

/**
 * @param string|null $ownModule the feature the test file belongs to (Modules/<it>/Tests): a test of Vip that asks for Vip needs nothing from another feature
 * @param array{helpers?:array,traits?:array} $context what test_needs_context() read from the support files
 * @return array{required:list<string>,declared:list<string>,opaque:list<string>}
 *   required: modules the file asks for with a literal; declared: modules of its needs: groups; opaque: skips the scan cannot name a module for
 */
function test_needs_scan(string $source, ?string $ownModule = null, array $context = []): array
{
    $code = test_needs_strip($source, $docs);
    $consts = test_needs_consts($code);
    $required = [];
    $opaque = [];

    if (preg_match_all('/\b(requireFeatures|needsFeatures)\s*\(/', $code, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            [$text, $pos] = $hit[0];
            if (preg_match('/function\s*&?\s*$/', substr($code, max(0, $pos - 12), min(12, $pos)))) {
                continue;   // the definition of the helper
            }
            $args = test_needs_balanced($code, $pos + strlen($text) - 1) ?? '';
            if (str_contains($args, 'property_exists')) {
                continue;   // the trait's own forwarding of the property, read below
            }
            array_push($required, ...test_needs_names($args, $consts));
            if (test_needs_names($args, $consts) === [] || test_needs_has_unknown($args, $consts)) {
                $opaque[] = "dynamic {$hit[1][0]}()";
            }
        }
    }
    if (preg_match_all('/\$needsFeatures\s*=\s*(?=\[|array\s*\()/', $code, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            $at = $hit[0][1] + strlen($hit[0][0]);
            $open = $code[$at] === '[' ? $at : strpos($code, '(', $at);
            $list = test_needs_balanced($code, $open) ?? '';
            array_push($required, ...test_needs_names($list, $consts));
            if (test_needs_has_unknown($list, $consts)) {
                $opaque[] = 'dynamic $needsFeatures';
            }
        }
    }

    $skipsHere = str_contains($code, 'markTestSkipped(');
    if ($skipsHere) {
        array_push($required, ...test_needs_loader_literals($code));
        if (preg_match('/\bModule::(?:has|isEnabled|find|findOrFail)\(\s*\$/', $code)) {
            $opaque[] = 'Module::has(variable) with a skip';
        }
    }

    foreach ($context['helpers'] ?? [] as $name => $info) {
        if (preg_match('/(?:->|::)' . preg_quote((string) $name, '/') . '\s*\(/', $code)) {
            array_push($required, ...$info['modules']);
            if ($info['opaque']) {
                $opaque[] = "helper {$name}()";
            }
        }
    }
    foreach ($context['traits'] ?? [] as $name => $info) {
        if (preg_match('/\buse\s+(?:[A-Za-z0-9_\\\\]*\\\\)?' . preg_quote((string) $name, '/') . '\s*[;,{]/', $code)) {
            array_push($required, ...$info['modules']);
            if ($info['opaque']) {
                $opaque[] = "trait {$name}";
            }
        }
    }

    $declared = [];
    $attributes = '';
    $depth = 0;
    $in = false;
    foreach (token_get_all($source) as $t) {   // a group is read where PHP reads an attribute, never in a string
        if (is_array($t) && $t[0] === T_ATTRIBUTE) {
            $in = true;
            $depth = 1;
            $attributes .= ' ';

            continue;
        }
        if ($in) {
            $s = is_array($t) ? $t[1] : $t;
            $depth += $s === '[' ? 1 : ($s === ']' ? -1 : 0);
            if ($depth === 0) {
                $in = false;
            } else {
                $attributes .= $s;
            }
        }
    }
    if (preg_match_all('/(?<![A-Za-z0-9_])Group\(\s*(?:name:\s*)?[\'"]needs:([A-Za-z0-9_]+)[\'"]\s*\)/', $attributes, $m)) {
        array_push($declared, ...$m[1]);
    }
    foreach ($docs as $doc) {
        if (preg_match_all('/(?:^|\n)[ \t]*(?:\/\*\*|\*)?[ \t]*@group[ \t]+needs:([A-Za-z0-9_]+)[ \t]*(?:\*\/)?[ \t]*(?=\n|$)/', $doc, $m)) {
            array_push($declared, ...$m[1]);
        }
    }

    $required = array_values(array_unique(array_diff($required, [$ownModule])));
    $declared = array_values(array_unique($declared));
    $opaque = array_values(array_unique($opaque));
    sort($required);
    sort($declared);
    sort($opaque);

    return ['required' => $required, 'declared' => $declared, 'opaque' => $opaque];
}

/** @return list<string> root-relative paths of the test files of the repository (tests/ and Modules/<X>/Tests), sorted */
function test_needs_files(string $root): array
{
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $dirs = ['tests'];
    foreach (glob($root . '/Modules/*/Tests', GLOB_ONLYDIR) ?: [] as $d) {
        $dirs[] = ltrim(substr(str_replace('\\', '/', $d), strlen($root)), '/');
    }
    $out = [];
    foreach ($dirs as $dir) {
        if (! is_dir("{$root}/{$dir}")) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), 'Test.php')) {
                $out[] = ltrim(substr(str_replace('\\', '/', $f->getPathname()), strlen($root)), '/');
            }
        }
    }
    sort($out);

    return $out;
}

/**
 * `needs:browser` is the one group that names no module: a test that lays the panel out in a real Chrome (Tests\Support\ProbesPanelPage) carries it,
 * and tools/test-groups.php leaves it out of a run on a machine with no browser to measure with (node and Chrome/Chromium), the same way it leaves out
 * the group of a feature that is not there. The browser: CHROME_PATH, the Windows install, then chromium / chromium-browser / google-chrome(-stable)
 * on the PATH (the Linux CI). Answers the path of the browser, or null when node or the browser is missing.
 */
const TEST_NEEDS_BROWSER = 'browser';

function test_needs_browser(): ?string
{
    if (! str_starts_with(trim((string) @shell_exec('node --version 2>&1')), 'v')) {
        return null;
    }
    $env = getenv('CHROME_PATH');
    if (is_string($env) && $env !== '') {
        return is_file($env) ? $env : null;
    }
    if (is_file('C:/Program Files/Google/Chrome/Application/chrome.exe')) {
        return 'C:/Program Files/Google/Chrome/Application/chrome.exe';
    }
    if (DIRECTORY_SEPARATOR === '/') {
        foreach (['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable'] as $bin) {
            $path = trim((string) @shell_exec('command -v ' . $bin . ' 2>/dev/null'));
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }
    }

    return null;
}

/**
 * `needs:ffmpeg` names no module either: a test that runs the ffmpeg program (a video frame cut) carries it, and tools/test-groups.php leaves it out
 * of a run on a machine where `ffmpeg` is not on the PATH, as it does for needs:browser. Answers the path of ffmpeg, or null when it is missing.
 */
const TEST_NEEDS_FFMPEG = 'ffmpeg';

function test_needs_ffmpeg(): ?string
{
    $found = (string) @shell_exec(DIRECTORY_SEPARATOR === '/' ? 'command -v ffmpeg 2>/dev/null' : 'where ffmpeg 2>NUL');
    $path = trim((string) strtok($found, "\r\n"));

    return $path !== '' && is_file($path) ? $path : null;
}

/**
 * `needs:flutter` names no module either: a test that runs `flutter test` itself (that a tag of ci-app-needs.py is one package:test loads) carries
 * it, and tools/test-groups.php leaves it out of a run on a machine with no flutter. The runners of this repo (ghci on Jeddah) have no flutter on
 * the PATH but one in ~/flutter, so: FLUTTER_BIN, the PATH, ~/flutter/bin/flutter, /opt/flutter/bin/flutter. Answers its path, or null.
 */
const TEST_NEEDS_FLUTTER = 'flutter';

function test_needs_flutter(): ?string
{
    $env = getenv('FLUTTER_BIN');
    if (is_string($env) && $env !== '') {
        return is_file($env) ? $env : null;
    }
    $found = (string) @shell_exec(DIRECTORY_SEPARATOR === '/' ? 'command -v flutter 2>/dev/null' : 'where flutter 2>NUL');
    $path = trim((string) strtok($found, "\r\n"));
    if ($path !== '' && is_file($path)) {
        return $path;
    }
    $home = getenv('HOME');
    foreach ([is_string($home) && $home !== '' ? $home . '/flutter/bin/flutter' : null, '/opt/flutter/bin/flutter'] as $candidate) {
        if ($candidate !== null && is_file($candidate) && is_executable($candidate)) {
            return $candidate;
        }
    }

    return null;
}

/** the needs: groups that name a program of the host, not a feature: never a feature to install, never a feature left out */
const TEST_NEEDS_HOST_TOOLS = [TEST_NEEDS_BROWSER, TEST_NEEDS_FFMPEG, TEST_NEEDS_FLUTTER];
