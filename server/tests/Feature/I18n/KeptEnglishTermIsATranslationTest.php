<?php

namespace Tests\Feature\I18n;

use App\Models\I18n\TranslationValue;
use App\Support\I18n\AppBundle;
use App\Support\I18n\DefaultLanguageReadiness;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A language file that writes a text equal to its key ("ID: {id}": "ID: {id}") says on purpose "this stays in English". The importer used to
 * read that as "not translated" and write no row, so on every server the key had no text in any language (English is the key itself) and the
 * language counted it as missing for good: no file and no sync could close it, and the language could never become the default.
 * Now the chosen text is the language's value, on the first install and on every sync. A key that is not English is no translation of
 * anything: it stays missing and the report names it.
 */
class KeptEnglishTermIsATranslationTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 0], ['ar', 1, 1]]);
        DB::table('translation_keys')->delete();
        DB::table('translation_versions')->delete();
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    /** @param array<string, array<string, string>> $files code => texts */
    private function appDir(array $files): string
    {
        $dir = $this->root . '/app-texts';
        @mkdir($dir);
        foreach (glob($dir . '/*.json') ?: [] as $old) {
            unlink($old);
        }
        $keys = [];
        foreach ($files as $code => $texts) {
            file_put_contents("{$dir}/{$code}.json", json_encode($texts, JSON_UNESCAPED_UNICODE));
            $keys += array_flip(array_keys($texts));
        }
        file_put_contents($dir . '/keys.json', json_encode(array_map('strval', array_keys($keys)), JSON_UNESCAPED_UNICODE));

        return $dir;
    }

    private function valueOf(string $key, string $code): ?object
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.key_text', $key)->where('v.language_code', $code)->first(['v.text', 'v.origin']);
    }

    public function test_the_first_install_gives_a_kept_term_its_arabic_text_so_arabic_is_complete(): void
    {
        $this->importer()->importAppAssets($this->appDir(['ar' => ['ID: {id}' => 'ID: {id}', 'Save' => 'حفظ']]), false, false);

        $value = $this->valueOf('ID: {id}', 'ar');
        $this->assertNotNull($value, 'the key had no text in any language');
        $this->assertSame('ID: {id}', $value->text);
        $this->assertSame(TranslationValue::ORIGIN_FILE, (int) $value->origin);
        $this->assertSame(0, DefaultLanguageReadiness::missing('ar'), 'a term the file keeps in English is not a missing text');

        $bundle = AppBundle::build('ar');
        $this->assertSame('حفظ', $bundle['Save'] ?? null);
        $this->assertArrayNotHasKey('ID: {id}', $bundle, 'the app keeps its own text for a term equal to its key, as before');
    }

    /**
     * What the phones receive, as AppBundle is today: rows() reads every text, and build() drops at its end the texts equal to their key, so
     * the new kept-term row reaches no phone - not in the full bundle, not in the delta after a sync, not borrowed by another language.
     */
    public function test_the_phones_never_receive_a_text_equal_to_its_key_in_the_bundle_the_delta_or_a_borrowing_language(): void
    {
        DB::table('languages')->insert([
            'code' => 'fr', 'name' => 'fr', 'native_name' => 'fr', 'direction' => 'LTR', 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        \App\Models\Language::flushRegistry();
        $dir = $this->appDir(['ar' => ['ID: {id}' => 'ID: {id}', 'Save' => 'حفظ']]);
        $this->importer()->importAppAssets($dir, false, false);
        $this->assertSame('ID: {id}', $this->valueOf('ID: {id}', 'ar')?->text, 'the row the bundle is asked to leave out is there');

        $this->assertSame(['Save' => 'حفظ'], $this->getJson('/api/i18n/bundle/ar')->assertOk()->json('strings'));
        $this->assertSame(['Save' => 'حفظ'], $this->getJson('/api/i18n/bundle/fr')->assertOk()->json('strings'), 'fr borrows the default\'s texts, not the kept term');

        // a server installed before this change: the row comes on the sync, and the difference the phones download does not carry it
        DB::table('translation_values')->where('text', 'ID: {id}')->delete();
        $since = AppBundle::versions()['ar'];
        $this->importer()->importAppAssets($dir, false, true);
        $this->assertNotNull($this->valueOf('ID: {id}', 'ar'));

        $delta = $this->getJson('/api/i18n/delta/ar?since=' . $since)->assertOk()->json();
        $this->assertArrayNotHasKey('ID: {id}', (array) ($delta['full'] ? $delta['strings'] : $delta['set']));
        $this->assertSame(['Save' => 'حفظ'], $this->getJson('/api/i18n/bundle/ar')->assertOk()->json('strings'));
    }

    public function test_a_server_that_already_has_the_key_without_a_text_gets_it_on_the_next_sync(): void
    {
        $dir = $this->appDir(['ar' => ['ID: {id}' => 'ID: {id}']]);
        $this->importer()->importAppAssets($dir, false, false);
        DB::table('translation_values')->delete();
        $this->assertSame(1, DefaultLanguageReadiness::missing('ar'), 'the state a server installed before this change is in');

        $report = $this->importer()->importAppAssets($dir, false, true);

        $this->assertSame('ID: {id}', $this->valueOf('ID: {id}', 'ar')?->text);
        $this->assertSame(1, $report['values_new']);
        $this->assertSame(0, DefaultLanguageReadiness::missing('ar'));
    }

    public function test_a_text_an_admin_wrote_for_the_kept_term_is_left_alone(): void
    {
        $dir = $this->appDir(['ar' => ['ID: {id}' => 'ID: {id}']]);
        $this->importer()->importAppAssets($dir, false, false);
        DB::table('translation_values')->where('language_code', 'ar')->update(['text' => 'المعرّف: {id}', 'origin' => TranslationValue::ORIGIN_MANUAL]);

        $this->importer()->importAppAssets($dir, false, true);

        $this->assertSame('المعرّف: {id}', $this->valueOf('ID: {id}', 'ar')->text);
    }

    public function test_english_equal_to_its_key_is_still_no_row_because_the_key_is_the_english(): void
    {
        $this->importer()->importAppAssets($this->appDir(['en' => ['ID: {id}' => 'ID: {id}'], 'ar' => ['ID: {id}' => 'ID: {id}']]), false, false);

        $this->assertNull($this->valueOf('ID: {id}', 'en'));
        $this->assertSame('ID: {id}', $this->valueOf('ID: {id}', 'ar')?->text);
    }

    public function test_an_app_key_written_in_arabic_stays_missing_and_the_report_names_it(): void
    {
        $report = $this->importer()->importAppAssets($this->appDir(['ar' => ['حفظ' => 'حفظ', 'Save' => 'حفظ']]), false, false);

        $this->assertNull($this->valueOf('حفظ', 'ar'), 'a key that is not English translates nothing');
        $this->assertSame(1, DefaultLanguageReadiness::missing('ar'));
        $this->assertSame(1, $report['values_rejected']);
        $this->assertSame([['feature' => 'base', 'language' => 'ar', 'key' => 'حفظ', 'reasons' => ['key_not_english']]], $report['rejected']);
    }

    public function test_a_panel_text_equal_to_its_key_is_a_value_too_and_an_arabic_panel_key_is_named(): void
    {
        $this->langJson('en', ['WhatsApp' => 'WhatsApp']);
        $this->langJson('ar', ['WhatsApp' => 'WhatsApp', 'PK' => 'PK', 'المحفظة' => 'المحفظة']);

        $report = $this->importer()->importFiles(false, false);

        $this->assertSame('WhatsApp', $this->valueOf('WhatsApp', 'ar')?->text);
        $this->assertSame('PK', $this->valueOf('PK', 'ar')?->text);
        $this->assertNull($this->valueOf('WhatsApp', 'en'), 'English equal to its key is the key itself');
        $this->assertNull($this->valueOf('المحفظة', 'ar'));
        $this->assertSame([['feature' => 'base', 'language' => 'ar', 'key' => 'المحفظة', 'reasons' => ['key_not_english']]], $report['rejected']);
    }

    public function test_a_key_with_only_placeholders_and_latin_letters_is_english(): void
    {
        $report = $this->importer()->importAppAssets($this->appDir(['ar' => ['Lv.{level}' => 'Lv.{level}', 'VIP :level' => 'VIP :level']]), false, false);

        $this->assertSame('Lv.{level}', $this->valueOf('Lv.{level}', 'ar')?->text);
        $this->assertSame('VIP :level', $this->valueOf('VIP :level', 'ar')?->text);
        $this->assertSame([], $report['rejected']);
    }
}
