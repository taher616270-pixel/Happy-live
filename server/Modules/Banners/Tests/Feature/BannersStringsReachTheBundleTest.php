<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Support\I18n\AppBundle;
use App\Support\I18n\TranslationImporter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The app carries no translation file: a screen asks the bundle the server builds for its English key. Every text of the banners strings
 * file (the skip button, the empty-events card, the missing chat app sentence) must be in the Arabic bundle the importer builds from the
 * feature's own file, and the request the app makes for that bundle must carry it.
 */
final class BannersStringsReachTheBundleTest extends TestCase
{
    use DatabaseTransactions;

    private function stringsFile(): ?string
    {
        foreach ([getenv('APP_REPO_PATH') ?: null, dirname(__DIR__, 5) . '/app', dirname(__DIR__, 6) . '/app'] as $root) {
            if ($root !== null && is_file($f = $root . '/lib/src/features/banners/banners_strings.dart')) {
                return $f;
            }
        }

        return null;
    }

    /** @return array<string, string> constant => English text */
    private function keys(string $file): array
    {
        $out = [];
        preg_match_all('/static const String (\w+)\s*=\s*((?:\s*(?:"[^"\n]*"|\'[^\'\n]*\'))+)\s*;/', (string) file_get_contents($file), $found, PREG_SET_ORDER);
        foreach ($found as $one) {
            preg_match_all('/"([^"\n]*)"|\'([^\'\n]*)\'/', $one[2], $parts, PREG_SET_ORDER);
            $out[$one[1]] = stripcslashes(implode('', array_map(fn ($p) => $p[1] !== '' ? $p[1] : ($p[2] ?? ''), $parts)));
        }

        return $out;
    }

    public function test_every_banner_text_of_the_app_reads_arabic_through_the_bundle_request(): void
    {
        $file = $this->stringsFile();
        if ($file === null) {
            $this->markTestSkipped('no app checkout next to the backend (set APP_REPO_PATH)');
        }
        TranslationImporter::forApp()->importOwnedAppAssets(false, refresh: true);
        $keys = $this->keys($file);
        $this->assertSame(['noEventsNow', 'noEventsNowMsg', 'skip', 'chatAppMissing'], array_keys($keys));
        $bundle = AppBundle::build('ar');
        $served = $this->getJson('/api/i18n/bundle/ar')->assertOk()->json();
        $served = $served['data']['strings'] ?? $served['data'] ?? $served['strings'] ?? $served;

        $missing = [];
        foreach ($keys as $constant => $english) {
            foreach ([$bundle, $served] as $where => $texts) {
                if (($texts[$english] ?? '') === '' || $texts[$english] === $english) {
                    $missing[] = ($where === 0 ? 'built' : 'served') . " {$constant} => {$english}";
                }
            }
        }
        $this->assertSame([], $missing, 'these banner texts would read English on the phone');
        $this->assertSame('تخطى', $bundle['Skip']);
        $this->assertSame('يرجى التأكد من تثبيت تطبيق WhatsApp على جهازك.', $bundle[$keys['chatAppMissing']]);
    }
}
