<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Unit;

use Tests\TestCase;

/**
 * Owner rule: Palestine is named Palestine. ICU's old names must not come back as data in any file of the profile. Allowed: the
 * migration that rewrites them (it has to know the old names), the tests, the changelog, and comment lines.
 */
final class ProfileNeverNamesPalestineTheTerritoriesTest extends TestCase
{
    public function test_no_file_of_the_profile_holds_the_old_icu_name_of_palestine(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace(chr(92), '/', $file->getPathname());
            if (! $file->isFile() || str_contains($path, '/Tests/') || str_contains($path, '/node_modules/') || str_ends_with($path, '/CHANGELOG.md')
                || str_ends_with($path, '2026_11_30_100000_name_palestine_palestine_in_every_language.php')
                || ! preg_match('/\.(php|json|js|blade\.php|md|txt)$/', $path)) {
                continue;
            }
            foreach (file($path) ?: [] as $n => $line) {
                $t = ltrim($line);
                if (str_starts_with($t, '*') || str_starts_with($t, '//') || str_starts_with($t, '/*')) {
                    continue;
                }
                if (stripos($line, 'Palestinian Territor') !== false || str_contains($line, 'الأراضي الفلسطينية') || str_contains($line, 'الاراضي الفلسطينية')) {
                    $found[] = substr($path, strlen($root)).':'.($n + 1);
                }
            }
        }
        $this->assertSame([], $found, 'the old name of Palestine is back');
    }

    public function test_the_seeder_names_ps_palestine_in_english_and_arabic(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2).'/Database/Seeders/WorldCountriesSeeder.php');
        $this->assertMatchesRegularExpression('/\'iso\' => \'PS\'[^\n]*\'en\' => "Palestine"/', $src);
        $this->assertStringContainsString('فلسطين', $src);
    }
}
