<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Providers;

use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * The VIP asked for an Arabic text while it booted, before the base had added the JSON text folders of the other features, and the translator
 * kept that incomplete Arabic: after the boot a text of any other feature came out in English. Nothing here asks for a text at boot now.
 */
final class VipBootDoesNotFreezeTheTranslatorTest extends TestCase
{
    public function test_after_the_full_boot_a_text_of_another_feature_comes_out_in_arabic(): void
    {
        $checked = 0;
        $frozen = [];
        // a key the base words itself wins over the module's own file, so only the module's own keys can show a frozen translator
        $base = (array) json_decode((string) file_get_contents(base_path('resources/lang/ar.json')), true);
        // nor can a key two features both word (the later folder wins)
        $shared = [];
        foreach (Module::allEnabled() as $module) {
            $own = $module->getPath() . '/Resources/lang/ar.json';
            foreach (is_file($own) ? array_keys((array) json_decode((string) file_get_contents($own), true)) : [] as $k) {
                $shared[$k] = ($shared[$k] ?? 0) + 1;
            }
        }
        foreach (Module::allEnabled() as $module) {
            if ($module->getName() === 'Vip') {
                continue;
            }
            $file = $module->getPath() . '/Resources/lang/ar.json';
            $lines = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
            foreach ($lines as $key => $text) {
                if (is_string($text) && $text !== $key && ! array_key_exists($key, $base) && $shared[$key] === 1 && preg_match('/\p{Arabic}/u', $text) && ! str_contains($key, ':')) {
                    $checked++;
                    if (app('translator')->get($key, [], 'ar') !== $text) {
                        $frozen[] = "{$module->getName()}: {$key}";
                    }
                }
            }
        }

        $this->assertSame([], $frozen, 'texts of other features came out in English after the boot');
        $this->assertGreaterThan(1, $checked, 'the texts of other enabled features were checked');
    }
}
