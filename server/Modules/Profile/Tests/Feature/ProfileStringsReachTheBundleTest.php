<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Support\I18n\AppBundle;
use App\Support\I18n\TranslationImporter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The owner saw "Request sent" and "Cancel friend request" in English on his phone. The app carries no translation file: a screen asks the
 * bundle the server builds for its English key, so a key that is in the app's strings files but not in that bundle reads English. This
 * compares every text of the profile's strings files (ProfileStrings, SocialStrings, the first-info, country and UID ones) with the bundle the
 * importer builds from the feature's own files, not with the raw file.
 */
final class ProfileStringsReachTheBundleTest extends TestCase
{
    use DatabaseTransactions;

    private function appRoot(): ?string
    {
        foreach ([getenv('APP_REPO_PATH') ?: null, dirname(__DIR__, 5) . '/app', dirname(__DIR__, 6) . '/app'] as $root) {
            if ($root !== null && is_dir($root . '/lib/src/features/profile')) {
                return $root;
            }
        }

        return null;
    }

    /** @return array<string, string> "file:constant" => the English text (only constants written as text) */
    private function keys(string $root): array
    {
        $out = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/lib/src/features/profile', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! str_ends_with($file->getFilename(), '.dart') || ! str_contains(strtolower($file->getFilename()), 'strings')) {
                continue;
            }
            preg_match_all('/static const String (\w+)\s*=\s*((?:\s*(?:"[^"\n]*"|\'[^\'\n]*\'))+)\s*;/', (string) file_get_contents($file->getPathname()), $found, PREG_SET_ORDER);
            foreach ($found as $one) {
                preg_match_all('/"([^"\n]*)"|\'([^\'\n]*)\'/', $one[2], $parts, PREG_SET_ORDER);
                $text = '';
                foreach ($parts as $part) {
                    $text .= $part[1] !== '' ? $part[1] : ($part[2] ?? '');
                }
                $out[$file->getFilename() . ':' . $one[1]] = stripcslashes($text);
            }
        }

        return $out;
    }

    public function test_every_text_of_the_profile_strings_files_is_in_the_arabic_bundle_the_server_builds(): void
    {
        $root = $this->appRoot();
        if ($root === null) {
            $this->markTestSkipped('no app checkout next to the backend (set APP_REPO_PATH)');
        }
        TranslationImporter::forApp()->importOwnedAppAssets(false, refresh: true);
        $bundle = AppBundle::build('ar');
        $file = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json'), true, 512, JSON_THROW_ON_ERROR);

        $keys = $this->keys($root);
        $this->assertGreaterThan(30, count($keys), 'the strings files were read');
        $this->assertArrayHasKey('Request sent', array_flip($keys));
        $this->assertArrayHasKey('Cancel friend request', array_flip($keys));

        $missing = [];
        foreach ($keys as $where => $english) {
            $inBundle = isset($bundle[$english]) && $bundle[$english] !== '';
            $staysEnglish = ($file[$english] ?? null) === $english;
            if (! $inBundle && ! $staysEnglish) {
                $missing[] = "{$where} => {$english}";
            }
        }
        $this->assertSame([], $missing, 'these app texts would read English: they are not in the bundle the importer builds');
    }

    public function test_the_english_bundle_reads_following_and_followers_on_both_pages(): void
    {
        TranslationImporter::forApp()->importOwnedAppAssets(false, refresh: true);
        $en = AppBundle::build('en');

        $this->assertSame('Following', $en['My following'] ?? null);
        $this->assertSame('Followers', $en['My followers'] ?? null);
        $this->assertSame('Following', $en['Their following'] ?? null);
    }
}
