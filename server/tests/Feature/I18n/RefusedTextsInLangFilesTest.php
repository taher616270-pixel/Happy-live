<?php

namespace Tests\Feature\I18n;

use App\Support\I18n\TranslationGuard;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The importer refuses a text TranslationGuard does not accept and used to leave the key without it, so the user read the English one
 * (the Arabic "The PK was ended" was written with hidden bidi marks). This walks every file the import reads - the app texts
 * (`database/i18n/app`, `Modules/<X>/Resources/i18n/app`) and the lang files (`resources/lang`, `Modules/<X>/Resources/lang`, JSON and PHP) -
 * with the very rule the import applies (source = the English text of the same key, kept = false), and lists feature, file, key and rule.
 *
 * A text that is refused today and not fixed yet sits in i18n-refused-texts-allowlist.php with an end date.
 */
class RefusedTextsInLangFilesTest extends TestCase
{
    public function test_no_translated_text_is_refused_by_the_content_rule(): void
    {
        $allow = require __DIR__ . '/i18n-refused-texts-allowlist.php';
        $found = self::scan(base_path());

        $new = [];
        $expired = [];
        foreach ($found as $id => $row) {
            if (! isset($allow[$id])) {
                $new[] = $row['line'];
            } elseif ($allow[$id] < date('Y-m-d')) {
                $expired[] = $row['line'] . " (allowed until {$allow[$id]})";
            }
        }
        $stale = array_keys(array_diff_key(\Tests\Concerns\RecordedFilesOfThisTree::byPath($allow, dirname(__DIR__, 3)), $found));

        $this->assertSame([], $new, "These texts are refused by TranslationGuard, so the import skips them and the user sees the English text. Fix the text (a hidden bidi mark, a placeholder the source does not have...):\n" . implode("\n", $new));
        $this->assertSame([], $expired, "The allowance ran out, fix these texts:\n" . implode("\n", $expired));
        $this->assertSame([], $stale, "These allowlist lines are no longer refused: delete them from tests/Feature/I18n/i18n-refused-texts-allowlist.php:\n" . implode("\n", $stale));
    }

    public function test_the_scan_finds_a_hidden_bidi_mark_a_foreign_placeholder_and_reads_php_files_too(): void
    {
        $root = sys_get_temp_dir() . '/refused-texts-' . bin2hex(random_bytes(4));
        mkdir($root . '/Modules/Demo/Resources/i18n/app', 0777, true);
        mkdir($root . '/Modules/Demo/Resources/lang/en', 0777, true);
        mkdir($root . '/Modules/Demo/Resources/lang/ar', 0777, true);
        file_put_contents($root . '/Modules/Demo/Resources/i18n/app/en.json', json_encode(['The PK was ended' => 'The PK was ended', 'Fine' => 'Fine']));
        file_put_contents($root . '/Modules/Demo/Resources/i18n/app/ar.json', json_encode(['The PK was ended' => "\u{2066}PK\u{2069} \u{062A}\u{0645}", 'Fine' => 'Fine-ar'], JSON_UNESCAPED_UNICODE));
        file_put_contents($root . '/Modules/Demo/Resources/lang/en/admin.php', "<?php\nreturn ['hint' => 'Hello', 'nested' => ['a' => 'Total :count']];\n");
        file_put_contents($root . '/Modules/Demo/Resources/lang/ar/admin.php', "<?php\nreturn ['hint' => \"x \\u{2066}y\\u{2069}\", 'nested' => ['a' => 'المجموع :total']];\n");

        try {
            $found = self::scan($root);
        } finally {
            File::deleteDirectory($root);
        }

        $ids = array_keys($found);
        sort($ids);
        $this->assertSame([
            'Modules/Demo/Resources/i18n/app/ar.json|ar|The PK was ended',
            'Modules/Demo/Resources/lang/ar/admin.php|ar|admin.hint',
            'Modules/Demo/Resources/lang/ar/admin.php|ar|admin.nested.a',
        ], $ids);
        $this->assertStringContainsString('Demo', $found['Modules/Demo/Resources/i18n/app/ar.json|ar|The PK was ended']['line']);
        $this->assertStringContainsString('control', $found['Modules/Demo/Resources/i18n/app/ar.json|ar|The PK was ended']['line']);
        $this->assertStringContainsString('placeholders', $found['Modules/Demo/Resources/lang/ar/admin.php|ar|admin.nested.a']['line']);
    }

    /** @return array<string, array{line: string}> id (file|language|key) => the line to print */
    public static function scan(string $root): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $found = [];
        $check = function (string $file, string $code, string $key, string $source, mixed $text) use ($root, &$found): void {
            if ($code === 'en' || ! is_string($text) || $text === '' || $text === $key) {
                return;
            }
            $reasons = TranslationGuard::violations($source, $text, null, false);
            if ($reasons === []) {
                return;
            }
            $rel = ltrim(substr(str_replace('\\', '/', $file), strlen($root)), '/');
            $feature = preg_match('~^Modules/([^/]+)/~', $rel, $m) === 1 ? $m[1] : 'base';
            $found["{$rel}|{$code}|{$key}"] = ['line' => "[{$feature}] {$rel} ({$code}) key '{$key}': " . implode(', ', $reasons)];
        };

        $json = static function (string $file): array {
            $decoded = json_decode((string) file_get_contents($file), true);

            return is_array($decoded) ? $decoded : [];
        };

        // the app texts: all of them share one English source per key
        $appDirs = array_merge([$root . '/database/i18n/app'], glob($root . '/Modules/*/Resources/i18n/app', GLOB_ONLYDIR) ?: []);
        $appEn = [];
        foreach ($appDirs as $dir) {
            if (is_file($dir . '/en.json')) {
                $appEn = array_merge($appEn, $json($dir . '/en.json'));
            }
        }
        foreach ($appDirs as $dir) {
            foreach (glob($dir . '/*.json') ?: [] as $file) {
                $code = basename($file, '.json');
                if (in_array($code, ['keys', 'manifest'], true)) {
                    continue;
                }
                foreach ($json($file) as $key => $text) {
                    $check($file, $code, (string) $key, (is_string($appEn[$key] ?? null) ? $appEn[$key] : (string) $key), $text);
                }
            }
        }

        // the lang files: the base's and each feature's (a feature's JSON also reads the base's English as a fallback source)
        $baseEn = is_file($root . '/resources/lang/en.json') ? $json($root . '/resources/lang/en.json') : [];
        $langDirs = array_merge([$root . '/resources/lang'], glob($root . '/Modules/*/Resources/lang', GLOB_ONLYDIR) ?: []);
        foreach ($langDirs as $dir) {
            $en = is_file($dir . '/en.json') ? array_merge($baseEn, $json($dir . '/en.json')) : $baseEn;
            foreach (glob($dir . '/*.json') ?: [] as $file) {
                $code = basename($file, '.json');
                foreach ($json($file) as $key => $text) {
                    $check($file, $code, (string) $key, (is_string($en[$key] ?? null) ? $en[$key] : (string) $key), $text);
                }
            }
            foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $codeDir) {
                $code = basename($codeDir);
                foreach (glob($codeDir . '/*.php') ?: [] as $file) {
                    $group = basename($file, '.php');
                    $lines = (static fn () => require $file)();
                    $enFile = $dir . '/en/' . $group . '.php';
                    $enLines = is_file($enFile) ? Arr::dot((array) (static fn () => require $enFile)()) : [];
                    foreach (Arr::dot(is_array($lines) ? $lines : []) as $key => $text) {
                        $check($file, $code, $group . '.' . $key, (is_string($enLines[$key] ?? null) ? $enLines[$key] : ''), $text);
                    }
                }
            }
        }

        return $found;
    }
}
