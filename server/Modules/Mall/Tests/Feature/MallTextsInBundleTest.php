<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature;

use App\Support\I18n\AppBundle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\I18n\I18nFixtures;
use Tests\TestCase;

/**
 * The words the store's app screens show must reach the app in its language bundle, not only sit in the module file: the app carries no
 * translation file of its own, a screen asks the bundle the server builds for its English key. "Store" (the title of the store tab) was held by
 * the app's own file alone until the module took it (2.1.17). Imported from the module's real Resources/i18n/app and read back through the
 * bundle the app downloads.
 *
 * Mutation: delete "Store" from Modules/Mall/Resources/i18n/app/ar.json and the Arabic case names the key.
 */
final class MallTextsInBundleTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    private const APP_TEXTS = 'Modules/Mall/Resources/i18n/app';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0]]);
        DB::table('translation_keys')->delete();
        DB::table('translation_versions')->delete();
        $this->importer()->importAppAssets(base_path(self::APP_TEXTS), false, false);
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    public function test_the_arabic_bundle_says_the_store_in_arabic(): void
    {
        $this->assertSame('المتجر', AppBundle::build('ar')['Store'] ?? null, 'ar bundle: Store');
    }

    public function test_store_is_a_registered_app_key_and_english_is_the_key_itself(): void
    {
        $this->assertSame(1, DB::table('translation_keys')->where('key_text', 'Store')->where('in_bundle', 1)->count(), 'registered: Store');
        $this->assertArrayNotHasKey('Store', AppBundle::build('en'), 'the en bundle must not replace the English key');
    }

    public function test_every_text_of_the_module_file_reaches_the_arabic_bundle(): void
    {
        $file = json_decode((string) file_get_contents(base_path(self::APP_TEXTS . '/ar.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertGreaterThan(20, count($file), 'the module file was read');

        $bundle = AppBundle::build('ar');
        $missing = [];
        foreach ($file as $english => $arabic) {
            if ($arabic !== $english && ($bundle[$english] ?? null) !== $arabic) {
                $missing[] = $english;
            }
        }

        $this->assertSame([], $missing, 'these texts of the module file are not in the Arabic bundle the importer builds');
    }

    /**
     * The time a worn item has left is written by the app from four texts of this file (a month, a day, an hour, a minute), each with its {count}:
     * the app typed "m" for both a month and a minute in every language before. A unit that lost its count, or kept the English, shows in the bag as a
     * bare word or as English in an Arabic screen.
     *
     * Mutation: delete "{count} min" from Modules/Mall/Resources/i18n/app/ar.json, or write it without {count}, and this names the unit.
     */
    public function test_the_time_left_units_reach_the_arabic_bundle_each_with_its_count(): void
    {
        $bundle = AppBundle::build('ar');
        $words = ['{count} mo' => 'شهر', '{count} d' => 'يوم', '{count} h' => 'ساعة', '{count} min' => 'دقيقة'];

        foreach ($words as $key => $word) {
            $this->assertSame(1, DB::table('translation_keys')->where('key_text', $key)->where('in_bundle', 1)->count(), 'registered: ' . $key);
            $arabic = $bundle[$key] ?? null;
            $this->assertIsString($arabic, 'ar bundle: ' . $key);
            $this->assertStringContainsString('{count}', $arabic, 'the count stays in: ' . $key);
            $this->assertStringContainsString($word, $arabic, 'the unit is said in Arabic: ' . $key);
        }
    }

    /**
     * Arabic says a count of two with a word of its own ("شهران", no number), three to ten with the plural ("3 أشهر") and eleven and more with the
     * singular again ("11 شهرًا"): "5 ساعة 7 دقيقة" is wrong Arabic. The app picks the form from the plural rules of the language and asks the file for
     * "two months", "{count} mo few" and "{count} mo many" (and the same for d, h and min, the dual without a number: "two days"). The length a ware lasts ("7 days" on a card of the store and under a card of the bag) uses the same forms with {days}: "{days} days few", "{days} days many" and the dual "two days". A language without them gets the plain text.
     *
     * Mutation: delete "{count} h few" from Modules/Mall/Resources/i18n/app/ar.json, or write the plain "{count} ساعة" in it, and this names the form.
     */
    public function test_the_time_left_forms_of_the_dual_and_the_plural_reach_the_arabic_bundle(): void
    {
        $bundle = AppBundle::build('ar');
        $forms = [
            'two months' => ['شهران', false], '{count} mo few' => ['أشهر', true], '{count} mo many' => ['شهرًا', true],
            'two days' => ['يومان', false], '{count} d few' => ['أيام', true], '{count} d many' => ['يومًا', true],
            'two hours' => ['ساعتان', false], '{count} h few' => ['ساعات', true], '{count} h many' => ['ساعة', true],
            'two minutes' => ['دقيقتان', false], '{count} min few' => ['دقائق', true], '{count} min many' => ['دقيقة', true],
            '{days} days few' => ['أيام', true], '{days} days many' => ['يومًا', true],
        ];

        foreach ($forms as $key => [$word, $hasCount]) {
            $placeholder = str_contains($key, '{days}') ? '{days}' : '{count}';
            $this->assertSame(1, DB::table('translation_keys')->where('key_text', $key)->where('in_bundle', 1)->count(), 'registered: ' . $key);
            $arabic = $bundle[$key] ?? null;
            $this->assertIsString($arabic, 'ar bundle: ' . $key);
            $this->assertStringContainsString($word, $arabic, 'the form is said in Arabic: ' . $key);
            $hasCount
                ? $this->assertStringContainsString($placeholder, $arabic, 'the count stays in: ' . $key)
                : $this->assertStringNotContainsString($placeholder, $arabic, 'the dual says the number in its word: ' . $key);
        }
    }

    /**
     * The button that buys the selected product is a text of the module's app file ("Purchase"); it had no Arabic and the Arabic store showed the
     * English word on its main button.
     *
     * Mutation: delete "Purchase" from Modules/Mall/Resources/i18n/app/ar.json and this names it.
     */
    public function test_the_purchase_button_reaches_the_arabic_bundle(): void
    {
        $this->assertSame(1, DB::table('translation_keys')->where('key_text', 'Purchase')->where('in_bundle', 1)->count(), 'registered: Purchase');
        $this->assertSame('شراء', AppBundle::build('ar')['Purchase'] ?? null, 'ar bundle: Purchase');
    }
}
