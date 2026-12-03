<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Support\I18n\AppBundle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\I18n\I18nFixtures;
use Tests\TestCase;

/**
 * The words of the tappable phone number / public ID / small user card and of "message not found" must reach the app in its language
 * bundle, not only sit in the module file. Imported from the module's real Resources/i18n/app and read back through the bundle the app downloads.
 * English is the key itself (a text equal to its key is no entry in the bundle, the app keeps its own), so the English side is "the key is registered".
 *
 * Mutation: delete "Copy" or "You" from Modules/Chat/Resources/i18n/app/ar.json and the Arabic case names the key.
 */
final class ChatLinkAndCardTextsInBundleTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    private const TRANSLATED = [
        'Call' => 'اتصال',
        'Copy' => 'نسخ',
        'You' => 'أنت',
        'No user has this ID' => 'لا يوجد مستخدم بهذا ID',
        'This message could not be found' => 'تعذر العثور على هذه الرسالة',
        'Your message was not sent: "{word}" is not allowed.' => 'لم تُرسل رسالتك: كلمة «{word}» غير مسموح بها.',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0]]);
        DB::table('translation_keys')->delete();
        DB::table('translation_versions')->delete();
        $this->importer()->importAppAssets(base_path('Modules/Chat/Resources/i18n/app'), false, false);
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    public function test_the_arabic_bundle_has_each_word_translated(): void
    {
        $ar = AppBundle::build('ar');

        foreach (self::TRANSLATED as $key => $text) {
            $this->assertSame($text, $ar[$key] ?? null, "ar bundle: {$key}");
        }
    }

    public function test_every_word_is_a_registered_app_key_and_english_is_the_key_itself(): void
    {
        $en = AppBundle::build('en');

        foreach ([...array_keys(self::TRANSLATED), 'WhatsApp'] as $key) {
            $this->assertSame(1, DB::table('translation_keys')->where('key_text', $key)->where('in_bundle', 1)->count(), "registered: {$key}");
            $this->assertArrayNotHasKey($key, $en, "en bundle must not replace the English key: {$key}");
        }
    }

    public function test_the_product_name_stays_english_in_arabic(): void
    {
        $this->assertArrayNotHasKey('WhatsApp', AppBundle::build('ar'));
        $this->assertSame('WhatsApp', json_decode((string) file_get_contents(base_path('Modules/Chat/Resources/i18n/app/ar.json')), true)['WhatsApp']);
    }
}
