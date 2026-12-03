<?php

namespace Modules\Profile\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * the edit-profile screen showed "Edit profile", "Name", "Bio", "Change name", "Edit bio" in English because their keys were
 * missing from the Arabic file this feature ships. Every text the app's profile strings files hold is an English key, and each one needs its Arabic
 * here. Reads the app checkout named by APP_REPO_PATH and skips, saying so, when the variable is not set or names no app.
 */
class ProfileAppStringsHaveArabicTest extends TestCase
{
    private function appRoot(): ?string
    {
        // only the path the run names: an app folder found next to the backend may be any old checkout, and its texts say nothing about this server
        $root = getenv('APP_REPO_PATH') ?: null;

        return $root !== null && is_dir($root . '/lib/src/features/profile') ? $root : null;
    }

    /** @return array<string, string> constant name => the English text, of the constants a Dart source declares */
    private function constants(string $source): array
    {
        $out = [];
        preg_match_all('/static const String (\w+)\s*=\s*((?:\s*(?:"[^"\n]*"|\'[^\'\n]*\'))+)\s*;/', $source, $found, PREG_SET_ORDER);
        foreach ($found as $one) {
            preg_match_all('/"([^"\n]*)"|\'([^\'\n]*)\'/', $one[2], $parts, PREG_SET_ORDER);
            $text = '';
            foreach ($parts as $part) {
                $text .= $part[1] !== '' ? $part[1] : ($part[2] ?? '');
            }
            $out[$one[1]] = stripcslashes($text);
        }

        return $out;
    }

    /** @return list<string> the Dart files of the profile feature of the app */
    private function dartFiles(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/lib/src/features/profile', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (str_ends_with($file->getFilename(), '.dart')) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /** @return array<string, string> "file:constant" => the English text */
    private function keys(string $root): array
    {
        $out = [];
        foreach ($this->dartFiles($root) as $path) {
            if (! str_contains(strtolower(basename($path)), 'strings')) {
                continue;
            }
            foreach ($this->constants((string) file_get_contents($path)) as $name => $text) {
                $out[basename($path) . ':' . $name] = $text;
            }
        }

        return $out;
    }

    public function test_every_text_of_the_profile_strings_files_has_its_arabic(): void
    {
        $root = $this->appRoot();
        if ($root === null) {
            $this->markTestSkipped('APP_REPO_PATH is not set (or names no app checkout): set it to the app repo to read its profile strings');
        }
        $ar = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json'), true, 512, JSON_THROW_ON_ERROR);

        $keys = $this->keys($root);
        $this->assertGreaterThan(30, count($keys), 'the strings files were read');
        $missing = array_keys(array_filter($keys, fn (string $text): bool => ! array_key_exists($text, $ar)));
        $this->assertSame([], $missing, 'these app texts have no Arabic in Modules/Profile/Resources/i18n/app/ar.json');
    }

    /** a key two files carry has one Arabic across the product: the wording the one-term table decided for the keys this feature shares */
    public function test_the_keys_this_feature_shares_with_other_files_carry_the_decided_wording(): void
    {
        $ar = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('يبدو أنه لا يوجد أصدقاء هنا! 😔', $ar['It looks like there are no friends here! 😔']);
        $this->assertSame('لم تقم بإضافة أي أصدقاء.', $ar['You haven’t added any friends. ']);
        $this->assertSame('من فضلك أدخل بياناتك كاملة', $ar['Please enter your full details']);
        $this->assertSame('حجم الصورة كبير جدًا. يرجى اختيار صورة أصغر من 2 ميجابايت', $ar['The image size is too large. Please select an image smaller than 2 MB']);
    }

    /** the screens of the profile also print texts of the app's core list (StringManager): each has its Arabic in the base's file or in this one, not in another feature's */
    public function test_every_core_text_a_profile_screen_prints_has_its_arabic_in_the_base_or_here(): void
    {
        $root = $this->appRoot();
        $baseFile = dirname(__DIR__, 4) . '/database/i18n/app/ar.json';
        $core = $root === null ? '' : $root . '/lib/src/core/constants/string_manager.dart';
        if ($root === null || ! is_file($core) || ! is_file($baseFile)) {
            $this->markTestSkipped('APP_REPO_PATH is not set (or names no app checkout), or the base has no app texts file');
        }
        $ar = json_decode((string) file_get_contents($baseFile), true, 512, JSON_THROW_ON_ERROR)
            + json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json'), true, 512, JSON_THROW_ON_ERROR);
        $texts = $this->constants((string) file_get_contents($core));

        $missing = [];
        $used = 0;
        foreach ($this->dartFiles($root) as $path) {
            preg_match_all('/StringManager\.(\w+)/', (string) file_get_contents($path), $names);
            foreach ($names[1] as $name) {
                // a text with $name in it is filled at run time: the file holds it with the name in braces
                if (! isset($texts[$name]) || str_contains($texts[$name], '$')) {
                    continue;
                }
                $used++;
                if (! array_key_exists($texts[$name], $ar)) {
                    $missing[$name] = $texts[$name];
                }
            }
        }

        $this->assertGreaterThan(10, $used, 'the screens were read');
        $this->assertSame([], $missing, 'these core texts have no Arabic in the base or in Modules/Profile/Resources/i18n/app/ar.json');
    }
}
