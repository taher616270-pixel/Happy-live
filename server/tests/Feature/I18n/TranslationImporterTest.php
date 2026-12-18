<?php

namespace Tests\Feature\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Support\I18n\TranslationStats;
use App\Support\I18n\TranslationText;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** I18N-2: the importer, sync, classification and counters, against real files in a throw-away directory. */
class TranslationImporterTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n();
        DB::table('translation_keys')->delete();
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    public function test_importing_twice_changes_nothing_the_second_time(): void
    {
        $this->langJson('en', ['Save' => 'Save', 'user_title' => 'User title']);
        $this->langJson('ar', ['Save' => 'حفظ', 'user_title' => 'عنوان']);
        $this->group('en', 'admin', ['login' => 'Login', 'menu' => ['home' => 'Home']]);
        $this->group('ar', 'admin', ['login' => 'دخول', 'menu' => ['home' => 'الرئيسية']]);

        $first = $this->importer()->importFiles(false, false);
        $keys = TranslationKey::count();
        $values = TranslationValue::count();
        $second = $this->importer()->importFiles(false, false);

        $this->assertSame(4, $keys, 'two JSON keys and two group keys (admin.login, admin.menu.home)');
        $this->assertSame(['keys_new' => 4], ['keys_new' => $first['keys_new']]);
        $this->assertSame(0, $second['keys_new']);
        $this->assertSame(0, $second['values_new']);
        $this->assertSame($keys, TranslationKey::count());
        $this->assertSame($values, TranslationValue::count());
    }

    public function test_a_file_text_that_translates_a_kept_term_is_accepted(): void
    {
        $this->group('en', 'admin', ['find' => 'Search by ID']);
        $this->group('ar', 'admin', ['find' => 'ابحث بالرقم']);

        $report = $this->importer()->importFiles(false, false);

        $this->assertSame(0, $report['values_rejected'], 'a lang file is held to GlossaryTest, not to the kept terms (kept = false)');
        $this->assertSame('ابحث بالرقم', DB::table('translation_values')->where('language_code', 'ar')->value('text'));
    }
    public function test_an_app_plural_form_without_the_number_reaches_the_bundle_and_a_term_equal_to_its_key_is_a_value(): void
    {
        $dir = $this->root . '/app-assets';
        mkdir($dir);
        $one = '{left} days left one';
        $twoKey = '{left} days left two';
        file_put_contents($dir . '/ar.json', json_encode([
            $one => 'باقي يوم واحد',
            $twoKey => 'باقي يومان',
            '{left} days left other' => 'باقي {left} يوم',
            'WhatsApp' => 'WhatsApp',
        ], JSON_UNESCAPED_UNICODE));

        $report = $this->importer()->importAppAssets($dir, false, false);

        $this->assertSame(0, $report['values_rejected']);
        $texts = DB::table('translation_values')->join('translation_keys', 'translation_keys.id', '=', 'translation_values.key_id')
            ->where('language_code', 'ar')->pluck('text', 'key_text')->all();
        $this->assertSame('باقي يوم واحد', $texts[$one] ?? null);
        $this->assertSame('باقي يومان', $texts[$twoKey] ?? null);
        $this->assertSame('باقي {left} يوم', $texts['{left} days left other'] ?? null);
        $this->assertSame('WhatsApp', $texts['WhatsApp'] ?? null, 'a text the file keeps equal to its key is the language\'s chosen text, not a missing one');
    }

    public function test_a_refused_text_is_named_in_the_report_and_the_log_not_skipped_in_silence(): void
    {
        $dir = $this->root . '/app-assets';
        mkdir($dir);
        file_put_contents($dir . '/en.json', json_encode(['The PK was ended' => 'The PK was ended', 'Save' => 'Save']));
        file_put_contents($dir . '/ar.json', json_encode(['The PK was ended' => "\u{2066}PK\u{2069} \u{062A}\u{0645}", 'Save' => 'Save-ar'], JSON_UNESCAPED_UNICODE));
        Log::spy();

        $report = $this->importer()->importAppAssets($dir, false, false);

        $this->assertSame(1, $report['values_rejected']);
        $this->assertSame([['feature' => 'base', 'language' => 'ar', 'key' => 'The PK was ended', 'reasons' => ['control']]], $report['rejected']);
        Log::shouldHaveReceived('warning')->once()->with('i18n.value_rejected', ['feature' => 'base', 'language' => 'ar', 'key' => 'The PK was ended', 'reasons' => ['control']]);
    }
}
