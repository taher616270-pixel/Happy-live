<?php

namespace Modules\Live\Tests\Feature;

use App\Support\StripPlaces;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

/**
 * The live feature says where a banner strip may be shown in it (the list of broadcasts) and draws and stores none: the banners feature asks
 * the announced places, and a banner of this place is the banners feature's own.
 */
class LiveAnnouncesItsBannerPlaceTest extends TestCase
{
    public function test_the_list_of_broadcasts_is_an_announced_banner_place(): void
    {
        $this->assertContains('live_list', StripPlaces::ids());
    }

    public function test_the_place_is_named_in_the_language_of_the_panel(): void
    {
        $names = [];
        foreach (['en', 'ar'] as $locale) {
            App::setLocale($locale);
            $names[$locale] = StripPlaces::labels()['live_list'] ?? null;
        }
        App::setLocale('en');

        $this->assertSame('Live list', $names['en']);
        $this->assertSame('قائمة البث', $names['ar']);
    }

    public function test_the_live_feature_holds_no_banner_of_its_own(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Live'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/')) {
                continue;
            }
            $this->assertStringNotContainsString('Modules\\Banners', (string) file_get_contents($path), "{$path} names the banners feature");
        }
    }
}
