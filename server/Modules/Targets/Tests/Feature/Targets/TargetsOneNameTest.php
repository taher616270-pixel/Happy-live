<?php

namespace Modules\Targets\Tests\Feature\Targets;

use PHPUnit\Framework\TestCase;

/**
 * The add-on has one name, "Unit Target" in English and "تارجت الوحدة" in Arabic, every text that names it says that name, and its commands
 * write their messages in English.
 */
class TargetsOneNameTest extends TestCase
{
    public function test_the_add_on_is_named_unit_target_in_both_languages(): void
    {
        $lang = dirname(__DIR__, 3) . '/Resources/lang';

        $this->assertSame('Unit Target', (require $lang . '/en/feature.php')['name']);
        $this->assertSame('تارجت الوحدة', (require $lang . '/ar/feature.php')['name']);
    }

    public function test_every_arabic_text_that_names_the_add_on_says_its_one_name(): void
    {
        $resources = dirname(__DIR__, 3) . '/Resources';
        $name = (require $resources . '/lang/ar/feature.php')['name'];

        $other = [];
        foreach ($this->textFiles($resources) as $file) {
            preg_match_all('/تارجت\s+[^\s"\'،.:؛)]*وحد[^\s"\'،.:؛)]*/u', (string) file_get_contents($file), $found);
            foreach ($found[0] as $said) {
                if ($said !== $name) {
                    $other[] = substr($file, strlen($resources) + 1) . ': ' . $said;
                }
            }
        }

        $this->assertSame([], $other, 'the add-on is named ' . $name);
    }

    public function test_no_english_text_names_it_units_target(): void
    {
        $resources = dirname(__DIR__, 3) . '/Resources';

        $plural = [];
        foreach ($this->textFiles($resources) as $file) {
            if (preg_match_all('/\bUnits\s+Target\b/i', (string) file_get_contents($file), $found)) {
                $plural[] = substr($file, strlen($resources) + 1);
            }
        }

        $this->assertSame([], $plural, 'the English name is Unit Target');
    }

    /** nor "the agency targets", nor a bare «الأهداف» (the panel's word for the targets was a third name) */
    public function test_no_text_names_it_agency_targets(): void
    {
        $resources = dirname(__DIR__, 3) . '/Resources';

        $other = [];
        foreach ($this->textFiles($resources) as $file) {
            $data = str_ends_with($file, '.json') ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : require $file;
            array_walk_recursive($data, function ($text, $key) use (&$other, $file, $resources): void {
                if (preg_match('/تارجت\s+الوكال|\bagency\s+targets?\b|^\s*(ال)?أهداف\s*$/iu', (string) $text) === 1) {
                    $other[] = substr($file, strlen($resources) + 1) . ' ' . $key . ': ' . $text;
                }
            });
        }

        $this->assertSame([], $other, 'the add-on is named Unit Target / تارجت الوحدة, not the agency targets');
    }

    /** @return list<string> the texts of the add-on: the panel's and the app's, in every language */
    private function textFiles(string $resources): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($resources . '/lang', \FilesystemIterator::SKIP_DOTS)) as $f) {
            $files[] = $f->getPathname();
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($resources . '/i18n', \FilesystemIterator::SKIP_DOTS)) as $f) {
            $files[] = $f->getPathname();
        }
        $files = array_values(array_filter($files, fn (string $f) => preg_match('/\.(json|php)$/', $f) === 1));
        $this->assertNotEmpty($files, 'the texts of the add-on were not found');
        sort($files);

        return $files;
    }

    public function test_no_command_writes_an_arabic_message(): void
    {
        $files = glob(dirname(__DIR__, 3) . '/Console/*.php') ?: [];
        $this->assertNotEmpty($files, 'the commands of the add-on were not found');

        $arabic = [];
        foreach ($files as $file) {
            foreach (file($file) as $i => $line) {
                if (preg_match('/\p{Arabic}/u', $line)) {
                    $arabic[] = basename($file) . ':' . ($i + 1);
                }
            }
        }

        $this->assertSame([], $arabic, 'Arabic text in a command: ' . implode(', ', $arabic));
    }
}
