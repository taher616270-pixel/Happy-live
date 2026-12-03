<?php

namespace Tests\Feature\Pages;

use App\Models\Language;
use App\Models\Page;
use App\Support\I18n\ContentKeys;
use App\Support\LegalDocuments;
use Database\Seeders\LegalDocumentsDefaultsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Owner rule (2026-11-13): a text the panel holds is written ONCE (the default language's) and every other language is the translation
 * system's. A public page and the answers of the app say ONE text, in the reader's language, with the fallback (his language, the default
 * language, English, Arabic): never the two copies side by side.
 */
class PagesAreOneLanguageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        (new LegalDocumentsDefaultsSeeder())->run();
    }

    private function defaultIs(string $code): void
    {
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $code)->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    private function translate(Page $page, string $language, string $text): void
    {
        if (! DB::table('languages')->where('code', $language)->exists()) {
            DB::table('languages')->insert(['code' => $language, 'name' => $language, 'native_name' => $language, 'direction' => 'LTR', 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            Language::flushRegistry();
        }
        $key = ContentKeys::ensure('pages', $page->id, 'content_en', (string) $page->content_en);
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => $language, 'text' => $text, 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_public_page_prints_one_text_in_the_visitors_language_not_both_copies(): void
    {
        $this->defaultIs('en');
        Page::where('name', 'about')->update(['content_en' => '<p>English about text</p>', 'content' => '<p>نص عن التطبيق</p>']);
        Cache::flush();

        app()->setLocale('en');
        $this->get('/page/about')->assertOk()->assertSee('English about text', false)->assertDontSee('نص عن التطبيق', false);
    }

    public function test_the_page_falls_back_to_the_default_language_then_english_then_arabic(): void
    {
        $this->defaultIs('en');
        $page = Page::where('name', 'about')->firstOrFail();
        $page->update(['content_en' => '', 'content' => 'نص عربي فقط']);

        $this->assertSame('نص عربي فقط', LegalDocuments::pageText($page->refresh(), 'en'), 'English empty: the Arabic copy answers');

        $page->update(['content_en' => 'Plain English']);
        $this->assertSame('Plain English', LegalDocuments::pageText($page->refresh(), 'tr'), 'a language with no translation: the default language answers');
    }

    public function test_a_translation_of_the_text_is_what_a_reader_of_that_language_gets(): void
    {
        $this->defaultIs('en');
        $page = Page::where('name', 'privacy')->firstOrFail();
        $page->update(['content_en' => 'English privacy text', 'content' => 'نص الخصوصية']);
        $this->translate($page->refresh(), 'tr', 'Gizlilik metni');

        $this->assertSame('Gizlilik metni', LegalDocuments::pageText($page, 'tr'));
        $this->assertSame('نص الخصوصية', LegalDocuments::pageText($page, 'ar'));
        $this->assertSame('English privacy text', LegalDocuments::pageText($page, 'en'));
    }

    public function test_the_legal_endpoint_answers_any_language_of_the_server_with_the_fallback(): void
    {
        $this->defaultIs('en');
        $page = Page::where('name', 'terms')->firstOrFail();
        $page->update(['content_en' => 'English terms', 'content' => 'شروط عربية']);
        $this->translate($page->refresh(), 'tr', 'Turkce sartlar');
        Cache::flush();

        $this->getJson('/api/legal/terms?lang=tr')->assertOk()->assertJsonPath('data.text', 'Turkce sartlar');
        $this->getJson('/api/legal/terms?lang=ar')->assertOk()->assertJsonPath('data.text', 'شروط عربية');
        $this->getJson('/api/legal/terms?lang=zz')->assertOk()->assertJsonPath('data.text', 'English terms');
    }

    public function test_the_app_settings_say_each_document_once_in_the_readers_language_and_keep_the_old_pairs(): void
    {
        $this->defaultIs('en');
        Page::where('name', 'about')->update(['content_en' => 'About in English', 'content' => 'عن بالعربي']);
        Cache::flush();

        $user = \App\Models\User::factory()->create(['status' => 1]);
        $token = $user->createToken('api_token')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $data = $this->withHeaders(['Authorization' => 'Bearer ' . $token, \App\Http\Middleware\Localization::HEADER => 'ar'])->getJson('/api/config/settings')->assertOk()->json();
        $data = $data['data'] ?? $data;

        $this->assertSame('عن بالعربي', $data['about_us']);
        $this->assertArrayHasKey('app_title', $data);
        $this->assertArrayHasKey('privacy_policy', $data);
        $this->assertArrayHasKey('terms_of_service', $data);
        $this->assertSame('About in English', $data['about_us_en'], 'the old pair stays until the app has moved');
    }

    public function test_the_old_arabic_and_english_keys_of_the_settings_fall_back_when_a_language_has_no_text(): void
    {
        $this->defaultIs('en');
        Page::where('name', 'about')->update(['content_en' => 'Only English about', 'content' => '']);
        Cache::flush();
        $user = \App\Models\User::factory()->create(['status' => 1]);
        $token = $user->createToken('api_token')->plainTextToken;
        $this->app['auth']->forgetGuards();

        $data = $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson('/api/config/settings')->assertOk()->json();
        $data = $data['data'] ?? $data;

        $this->assertSame('Only English about', $data['about_us_ar'], 'the app ignores an empty text: the old Arabic key says the fallback');
        $this->assertSame('Only English about', $data['about_us_en']);
    }

    public function test_the_direction_of_a_public_page_follows_the_language_of_the_text_shown(): void
    {
        $this->defaultIs('en');
        Page::where('name', 'about')->update(['content_en' => 'Only English about', 'content' => '']);
        Cache::flush();

        // the visitor's language is set the way the site does it for this route: the localization middleware reads the X-localization header
        $html = $this->withHeaders([\App\Http\Middleware\Localization::HEADER => 'ar'])->get('/page/about')->assertOk()->getContent();
        $this->assertSame('ar', app()->getLocale(), 'the visitor really is an Arabic one');

        $this->assertStringContainsString('Only English about', $html);
        $this->assertStringContainsString('dir="ltr"', $html, 'an Arabic visitor shown the English text reads it left to right');
        $this->assertStringContainsString('lang="en"', $html);
    }

    public function test_the_old_english_key_says_the_english_text_and_the_arabic_key_the_arabic_one(): void
    {
        $this->defaultIs('en');
        Page::where('name', 'privacy')->update(['content_en' => 'English privacy words', 'content' => 'كلمات الخصوصية']);
        Cache::flush();
        $user = \App\Models\User::factory()->create(['status' => 1]);
        $token = $user->createToken('api_token')->plainTextToken;
        $this->app['auth']->forgetGuards();

        $data = $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson('/api/config/settings')->assertOk()->json();
        $data = $data['data'] ?? $data;

        $this->assertSame('English privacy words', $data['privacy_policy_en']);
        $this->assertSame('كلمات الخصوصية', $data['privacy_policy_ar']);
    }

    public function test_saving_the_english_text_writes_the_key_the_other_languages_are_translated_against(): void
    {
        $this->defaultIs('en');
        $page = Page::where('name', 'child-safety')->firstOrFail();

        $page->update(['content_en' => 'We keep minors out.']);

        $this->assertTrue(DB::table('translation_keys')->where('kind', 2)->where('key_hash', ContentKeys::hash('pages', $page->id, 'content_en'))->exists());
    }
}
