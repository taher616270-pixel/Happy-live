<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\CreatesApplication;

/**
 * "Remove base methods nothing calls" took UserCommon::arabicToEnglishNumbers away while eight files in the modules still called it: every report filtered by a
 * date answered 500. A base helper (app/Helpers/*) is called by the modules by name, and a scan for the callers of the module being cleaned does not see the
 * callers inside other modules. This reads every `Helper::method(` of the application and of the modules and fails when the helper has no such method.
 *
 * A call counts when the file names the helper in full (`\App\Helpers\UserCommon::x(`) or imports it (`use App\Helpers\UserCommon;`, with or without an alias);
 * comments and string literals are not code.
 */
final class HelperStaticCallsExistTest extends BaseTestCase
{
    use CreatesApplication;

    /**
     * Calls found missing, each for its owner to repair. Empty since VoiceRooms stopped asking Common::hasInPack() (which left the base for Mall's PackAccessService);
     * the list only shrinks, and a line that no longer fails has to leave it.
     */
    private const KNOWN = [];

    public function test_every_static_call_of_a_base_helper_names_a_method_that_exists(): void
    {
        $bs = chr(92);
        $root = dirname(__DIR__, 3);
        $helpers = [];
        foreach (glob($root . '/app/Helpers/*.php') ?: [] as $file) {
            $class = 'App' . $bs . 'Helpers' . $bs . basename($file, '.php');
            if (class_exists($class)) {
                $helpers[$class] = true;
            }
        }
        $this->assertGreaterThan(5, count($helpers), 'the helpers were found');

        $missing = [];
        $checked = 0;
        foreach ($this->phpFiles($root) as $path) {
            $code = $this->codeOf($path);
            $names = $this->namesOfTheHelpers($code, array_keys($helpers));
            if ($names === []) {
                continue;
            }
            foreach ($names as $alias => $class) {
                $pattern = '/(?<![A-Za-z0-9_' . preg_quote($bs, '/') . '])(?:' . preg_quote($bs, '/') . '?' . preg_quote($class, '/') . '|' . preg_quote($alias, '/') . ')::([A-Za-z_][A-Za-z0-9_]*)\s*\(/';
                if (! preg_match_all($pattern, $code, $m)) {
                    continue;
                }
                foreach (array_unique($m[1]) as $method) {
                    $checked++;
                    if (! method_exists($class, $method) && ! method_exists($class, '__callStatic')) {
                        $missing[] = substr(str_replace('\\', '/', $path), strlen(str_replace('\\', '/', $root)) + 1) . ': ' . $class . '::' . $method . '()';
                    }
                }
            }
        }

        $this->assertGreaterThan(50, $checked, 'the calls were found');
        $stale = array_values(array_diff(self::KNOWN, $missing));
        $this->assertSame([], $stale, "These known calls are fine now: take them out of KNOWN:\n" . implode("\n", $stale));
        $missing = array_values(array_diff($missing, self::KNOWN));
        $this->assertSame([], $missing, "These calls name a helper method that is gone. Put it back (or fix the callers) before removing it:\n" . implode("\n", $missing));
    }

    /** @return array<string,string> the name the file uses => the helper's class, for the helpers the file imports or names in full */
    private function namesOfTheHelpers(string $code, array $helpers): array
    {
        $bs = chr(92);
        $out = [];
        foreach ($helpers as $class) {
            if (str_contains($code, $bs . $class . '::') || preg_match('/(?<![A-Za-z0-9_' . preg_quote($bs, '/') . '])' . preg_quote($class, '/') . '::/', $code) === 1) {
                $out[$class] = $class;
            }
            if (preg_match('/^\s*use\s+' . preg_quote($class, '/') . '(?:\s+as\s+([A-Za-z0-9_]+))?\s*;/m', $code, $m)) {
                $short = ($m[1] ?? '') !== '' ? $m[1] : substr($class, strrpos($class, $bs) + 1);
                $out[$short] = $class;
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function phpFiles(string $root): array
    {
        $files = [];
        foreach ([$root . '/app', $root . '/routes'] as $dir) {
            $this->collect($dir, $files);
        }
        foreach (glob($root . '/Modules/*') ?: [] as $module) {
            $this->collect($module, $files);
        }

        return $files;
    }

    /** @param list<string> $files */
    private function collect(string $dir, array &$files): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if ($file->getExtension() === 'php' && ! str_contains($path, '/vendor/') && ! str_contains($path, '/Tests/')) {
                $files[] = $path;
            }
        }
    }

    private function codeOf(string $path): string
    {
        $out = '';
        foreach (token_get_all((string) file_get_contents($path)) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_INLINE_HTML], true)) {
                    $out .= str_repeat("\n", substr_count($token[1], "\n"));
                    continue;
                }
                $out .= $token[1];
                continue;
            }
            $out .= $token;
        }

        return $out;
    }
}
