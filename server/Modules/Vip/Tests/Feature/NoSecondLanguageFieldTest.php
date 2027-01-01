<?php

namespace Modules\Vip\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * owner 11-13: a text the VIP shows is ONE field in the default language, the rest are translations. No code of the feature reads or writes a
 * second-language column or key (name_en, title_en, description_en, en_name, en_title, e_name), neither of vip_privileges (dropped) nor of the
 * store's wares (Mall drops wares.name_en / title_en). Migrations (they fold the old columns), the one-off scripts, the changelog, the signature
 * and the tests are not code.
 */
class NoSecondLanguageFieldTest extends TestCase
{
    private const FORBIDDEN = '/\b(name_en|title_en|description_en|en_name|en_title|e_name|name_ar|title_ar)\b/';

    public function test_no_code_of_the_feature_names_a_second_language_field(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());
            if (! $file->isFile() || ! preg_match('/\.(php|json)$/', $path)
                || preg_match('#/(Tests|Database/Migrations|deploy/oneoff)/#', $path)
                || preg_match('#/(signature|migrations\.inventory|feature)\.json$#', $path)) {
                continue;
            }
            foreach (preg_split('/\R/', (string) file_get_contents($path)) as $i => $line) {
                // the one allowed place: the old registration of a kind (name + name_en) is still read, marked, until Chat, Mall and Profile register keys
                if (preg_match(self::FORBIDDEN, $line) && ! str_contains($line, 'LEGACY-REGISTRATION-KEY')) {
                    $hits[] = substr($path, strlen($root) + 1) . ':' . ($i + 1) . ' ' . trim($line);
                }
            }
        }

        $this->assertSame([], $hits, "a second-language field came back:\n" . implode("\n", $hits));
    }

    public function test_the_detector_sees_the_old_shape(): void
    {
        foreach (["return \$this->name_en;", "\$form->text('title_en', 'x');", "'en_name' => \$n", "pluck('en_name', 'type')"] as $old) {
            $this->assertSame(1, preg_match(self::FORBIDDEN, $old), $old);
        }
        $this->assertSame(0, preg_match(self::FORBIDDEN, "\$form->text('name', 'x'); // one field"));
    }
}
