<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Models\AppFeature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The strip of banners is a page the themes can draw in more than one way: `banners_splash.carousel`, `classic` (the default) and `compact`, declared in
 * `slots.theme_looks` of this feature's feature.json. What is tested here is the declaration as the themes feature reads it (DeclaredLooks, the same reader
 * the admin screen and the config answer use), not the JSON text: a rename of the point or of a look, a missing default, a label that is not a translation
 * key of this feature, or the feature being off, all show up here.
 */
final class BannersDeclareTheCarouselLooksTest extends TestCase
{
    use DatabaseTransactions;

    private const POINT = 'banners_splash.carousel';

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(\Modules\Themes\Services\DeclaredLooks::class)) {
            $this->markTestSkipped('the themes feature is not part of this install');
        }
        $this->switchBanners(1);
    }

    protected function tearDown(): void
    {
        $this->switchBanners(1);
        parent::tearDown();
    }

    private function switchBanners(int $status): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'banners_splash'], ['name' => 'banners_splash', 'status' => $status]);
        Cache::flush();
    }

    /** @return array<string, mixed> */
    private function declared(): array
    {
        $all = \Modules\Themes\Services\DeclaredLooks::all();
        $this->assertArrayHasKey(self::POINT, $all, 'the themes feature does not see the strip of banners as a page');

        return $all[self::POINT];
    }

    public function test_the_strip_is_a_declared_page_with_classic_as_the_default_and_compact_beside_it(): void
    {
        $point = $this->declared();

        $this->assertSame('banners_splash', $point['feature']);
        $this->assertSame('classic', $point['default']);
        $this->assertSame(['classic', 'compact'], array_keys($point['looks']));
        $this->assertTrue(\Modules\Themes\Services\DeclaredLooks::has(self::POINT, 'compact'));
        $this->assertFalse(\Modules\Themes\Services\DeclaredLooks::has(self::POINT, 'does_not_exist'));
    }

    public function test_the_names_are_translation_keys_of_the_feature_that_read_in_arabic_and_english(): void
    {
        $point = $this->declared();
        $labels = [$point['label'], ...array_column($point['looks'], 'label')];

        foreach ($labels as $key) {
            $this->assertStringStartsWith('banners_splash::', $key);
            foreach (['ar', 'en'] as $locale) {
                // hasForLocale: the fallback language must not hide a missing text
                $this->assertTrue(app('translator')->hasForLocale($key, $locale), "{$key} has no text in {$locale}");
                $shown = (string) __($key, [], $locale);
                $this->assertNotSame('', trim($shown));
            }
        }
        $this->assertNotSame(__($point['looks']['classic']['label'], [], 'ar'), __($point['looks']['compact']['label'], [], 'ar'), 'two looks, two names');
    }

    public function test_the_declaration_passes_the_manifest_rule_of_the_themes_feature(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Banners/feature.json')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([], \Modules\Themes\Services\DeclaredLooks::problems($manifest['slots']['theme_looks'], $manifest));
    }

    public function test_a_closed_banners_feature_declares_no_page(): void
    {
        $this->switchBanners(0);

        $this->assertArrayNotHasKey(self::POINT, \Modules\Themes\Services\DeclaredLooks::all());
    }
}
