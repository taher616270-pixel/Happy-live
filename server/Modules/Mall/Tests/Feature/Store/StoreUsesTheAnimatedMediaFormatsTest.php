<?php

namespace Modules\Mall\Tests\Feature\Store;

use Tests\TestCase;

/**
 * Owner 2026-11-11: no duplication of the animation kinds. The store used to carry its own copy of the formats (WareAnimatedTypes,
 * WareAnimationDetector); it requires `animated_media` now and reads the kinds and the select options from it.
 */
class StoreUsesTheAnimatedMediaFormatsTest extends TestCase
{
    public function test_the_store_requires_animated_media_and_keeps_no_copy_of_its_formats(): void
    {
        $manifest = json_decode((string) file_get_contents(module_path('Mall', 'feature.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertContains('animated_media@^1', $manifest['requires']);
        foreach (['WareAnimatedTypes', 'WareAnimationDetector'] as $copy) {
            $this->assertFileDoesNotExist(module_path('Mall', "Support/{$copy}.php"));
        }
    }

    public function test_the_ware_forms_offer_the_kinds_the_animated_media_names(): void
    {
        $source = (string) file_get_contents(module_path('Mall', 'Admin/Controllers/WareController.php'));
        $this->assertStringContainsString('AnimatedMedia::formOptions(', $source);
        $this->assertSame(['svga', 'vap', 'alpha', 'mp4', 'pag', 'lottie', 'png'], array_keys(\Modules\AnimatedMedia\Support\AnimatedMedia::formOptions()));
    }
}
