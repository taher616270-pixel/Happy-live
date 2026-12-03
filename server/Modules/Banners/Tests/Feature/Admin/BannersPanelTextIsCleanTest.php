<?php

namespace Modules\Banners\Tests\Feature\Admin;

use Tests\TestCase;

/**
 * Panel audit 2026-11-08: the banners pages showed a raw class name as a title ("CountryBannerRequest"), Egyptian dialect in the Arabic
 * text, an English name inside an Arabic sentence, and one page under two Arabic names. The texts are translation keys and the Arabic is
 * plain standard Arabic, so these checks read the feature's own files.
 */
final class BannersPanelTextIsCleanTest extends TestCase
{
    private const DIALECT = [
        'مفيش', 'دلوقتي', 'دلوقت', 'لسه', 'مينفعش', 'اللي', 'يستنى', 'مستني', 'لحد', 'عشان', 'ده', 'دي', 'دا', 'علطول', 'ازاي', 'إزاي',
        'فين', 'كده', 'معرفش', 'اترجعت', 'اتقفل', 'اتمسح', 'اتمسحت', 'اتعرف', 'اتعرفش', 'اتم', 'سيبه', 'امسح', 'اقفل', 'شغال', 'تانية',
        'تقدر', 'إنت', 'انت', 'بس', 'ليه', 'بيرجّع', 'بيرجع', 'بتوقّف', 'بتوقف', 'بتظهر', 'بتعرض', 'بتوافق', 'بتحجز', 'بتفضل', 'بتيجي',
        'بيتحكم', 'بيتردّ', 'بترفعها', 'بتغيّرها', 'ليها', 'جوه', 'برضه', 'حاجة', 'دول', 'يتعرض', 'مسحه',
    ];

    private function module(string $path): string
    {
        return dirname(__DIR__, 3) . '/' . $path;
    }

    /** @return array<string, string> */
    private function readJson(string $path): array
    {
        return json_decode((string) file_get_contents($this->module($path)), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    private function arabicTexts(): array
    {
        $texts = array_values($this->readJson('Resources/lang/ar.json'));
        $feature = require $this->module('Resources/lang/ar/feature.php');
        $texts = array_merge($texts, array_values($feature));
        $listing = $this->readJson('market/listing.json')['t']['ar'];
        foreach ($listing as $value) {
            $texts = array_merge($texts, (array) $value);
        }

        return array_values(array_filter($texts, 'is_string'));
    }

    public function test_no_panel_title_is_a_raw_class_name(): void
    {
        $en = $this->readJson('Resources/lang/en.json');
        foreach ($en as $key => $value) {
            $this->assertDoesNotMatchRegularExpression('/^[A-Z][a-z0-9]+(?:[A-Z][a-z0-9]+)+$/', $value, "the English text of \"$key\" is a raw class name");
        }
        foreach (glob($this->module('Admin/Controllers/*.php')) as $file) {
            $source = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/\$title\s*=\s*\'[A-Z][a-z0-9]+(?:[A-Z][a-z0-9]+)+\'/', $source, basename($file) . ' titles its page with a class name');
            $this->assertDoesNotMatchRegularExpression('/__\(\'(?:CountryBannerRequest|HomeCarousel)\'\)/', $source, basename($file) . ' asks for a class name as text');
        }
    }

    public function test_the_arabic_text_has_no_dialect(): void
    {
        $found = [];
        foreach ($this->arabicTexts() as $text) {
            $plain = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text);
            foreach (preg_split('/[^\p{Arabic}]+/u', (string) $plain, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                if (in_array($word, self::DIALECT, true)) {
                    $found[$word] = mb_substr($text, 0, 60);
                }
            }
        }
        $this->assertSame([], $found, 'dialect words in the Arabic text');
    }

    public function test_no_english_name_sits_inside_an_arabic_sentence(): void
    {
        $allowed = ['App', 'Go', 'ID', 'BD', 'CP'];
        $found = [];
        foreach ($this->readJson('Resources/lang/ar.json') as $key => $text) {
            $plain = preg_replace('/:[a-z_]+/', '', $text);
            if (preg_match_all('/[A-Za-z][A-Za-z\-]*/', (string) $plain, $m)) {
                $extra = array_diff($m[0], $allowed);
                if ($extra && preg_match('/\p{Arabic}/u', $plain)) {
                    $found[$key] = array_values($extra);
                }
            }
        }
        $this->assertSame([], $found, 'Latin words inside Arabic text');
    }

    public function test_the_requests_page_has_one_name_in_the_menu_the_title_and_the_keys(): void
    {
        $ar = $this->readJson('Resources/lang/ar.json');
        $en = $this->readJson('Resources/lang/en.json');
        $this->assertSame('طلبات البنرات', $ar['Banner Requests']);
        $this->assertSame($ar['Banner Requests'], $ar['CountryBannerRequest']);
        $this->assertSame($ar['Banner Requests'], $ar['country-banner-requests']);
        $this->assertSame('Banner Requests', $en['Banner Requests']);
        $this->assertSame('Banner Requests', $en['CountryBannerRequest']);
        $this->assertSame('Banner Requests', $en['country-banner-requests']);

        $menu = collect(json_decode((string) file_get_contents($this->module('feature.json')), true)['slots']['panel_menu'][0]['children'])
            ->firstWhere('uri', 'country-banner-requests');
        $this->assertSame('Banner Requests', $menu['title']);
        $this->assertSame('Banner Requests', (new \ReflectionClass(\Modules\Banners\Admin\Controllers\BannerRequestController::class))->getDefaultProperties()['title']);
    }

    public function test_splash_and_the_carousel_keep_one_arabic_spelling_each(): void
    {
        $ar = $this->readJson('Resources/lang/ar.json');
        $this->assertSame('السبلاش', $ar['Splash']);
        $this->assertSame($ar['Splash'], $ar['Banners']);
        $this->assertSame($ar['Splash'], $ar['banners']);
        $this->assertSame($ar['Home Carousels'], $ar['HomeCarousel']);
        $this->assertSame($ar['Home Carousels'], $ar['home-carousel']);
        $this->assertSame($ar['Carousel Settings'], $ar['banner Settings']);
        $en = $this->readJson('Resources/lang/en.json');
        $this->assertSame($en['Carousel Settings'], $en['banner Settings']);
    }

    public function test_the_requests_controller_gives_its_page_title_through_the_translation(): void
    {
        app()->setLocale('ar');
        $method = new \ReflectionMethod(\Modules\Banners\Admin\Controllers\BannerRequestController::class, 'title');
        $method->setAccessible(true);
        $controller = (new \ReflectionClass(\Modules\Banners\Admin\Controllers\BannerRequestController::class))->newInstanceWithoutConstructor();
        $this->assertSame('طلبات البنرات', $method->invoke($controller));
    }

    public function test_publish_now_is_spelled_right(): void
    {
        $this->assertSame('النشر الآن', $this->readJson('Resources/lang/ar.json')['Publish Now']);
    }
}
