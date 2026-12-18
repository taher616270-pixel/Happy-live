<?php

namespace Tests\Feature\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Support\I18n\TranslationStats;
use App\Support\I18n\TranslationWriter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A text a language does not have shows the DEFAULT language's text, never English, because an app owner who
 * made Arabic the default needs every word to be Arabic. The app downloads one bundle per language, so the server completes it.
 * Real HTTP kernel, real rows: ar is the default (Welcome, Goodbye), tr has only Welcome, nobody has "Untranslated".
 */
class AppBundleFallsBackToDefaultTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 0], ['ar', 1, 1], ['tr', 1, 0]]);
        DB::table('translation_keys')->delete();
        DB::table('translation_stats')->delete();
        DB::table('translation_versions')->delete();
        DB::table('translation_app_deltas')->delete();

        $dir = $this->root . '/app-assets';
        mkdir($dir);
        file_put_contents($dir . '/ar.json', json_encode(['Welcome' => 'أهلا', 'Goodbye' => 'مع السلامة'], JSON_UNESCAPED_UNICODE));
        file_put_contents($dir . '/tr.json', json_encode(['Welcome' => 'Hos geldin'], JSON_UNESCAPED_UNICODE));
        file_put_contents($dir . '/keys.json', json_encode(['Welcome', 'Goodbye', 'Untranslated']));
        $this->importer()->importAppAssets($dir, false, false);
        TranslationStats::recompute();
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    private function strings(string $code): array
    {
        return collect($this->getJson('/api/i18n/bundle/' . $code)->assertOk()->json('strings'))->sortKeys()->all();
    }

    private function version(string $code): int
    {
        return (int) $this->getJson('/api/i18n/bundle/' . $code)->assertOk()->json('version');
    }

    private function key(string $text): TranslationKey
    {
        return TranslationKey::query()->where('key_text', $text)->firstOrFail();
    }

    public function test_a_text_the_language_lacks_is_the_default_languages_text(): void
    {
        $this->assertSame(['Goodbye' => 'مع السلامة', 'Welcome' => 'Hos geldin'], $this->strings('tr'));
    }

    public function test_the_text_the_language_has_is_never_replaced_by_the_default(): void
    {
        $this->assertSame('Hos geldin', $this->strings('tr')['Welcome']);
    }

    public function test_english_chosen_on_purpose_stays_english(): void
    {
        // English is the language the keys are written in: the app's own files already say it, and Arabic must not leak into it
        $this->assertSame([], $this->strings('en'));
    }

    public function test_the_default_language_bundle_is_its_own_texts_only(): void
    {
        $this->assertSame(['Goodbye' => 'مع السلامة', 'Welcome' => 'أهلا'], $this->strings('ar'));
    }

    public function test_a_word_kept_as_its_english_key_is_not_overwritten_by_the_default(): void
    {
        // the translator wrote "Goodbye" for "Goodbye" on purpose: it has a text, so the default's Arabic must not replace it
        $key = $this->key('Goodbye');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'tr', 'text' => 'Goodbye', 'origin' => TranslationValue::ORIGIN_MANUAL, 'reviewed' => 1,
            'quarantined' => 0, 'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\Cache::flush();

        $this->assertArrayNotHasKey('Goodbye', $this->strings('tr'));
    }

    public function test_changing_a_default_text_moves_the_version_of_the_languages_that_borrow_it(): void
    {
        $this->assertSame('مع السلامة', $this->strings('tr')['Goodbye']);
        $before = $this->version('tr');
        $beforeEnglish = $this->version('en');

        TranslationWriter::save($this->key('Goodbye'), 'ar', 'وداعا', TranslationValue::ORIGIN_MANUAL);

        $this->assertSame($before + 1, $this->version('tr'));
        $this->assertSame('وداعا', $this->strings('tr')['Goodbye']);
        // English borrows nothing, so its version has no reason to move
        $this->assertSame($beforeEnglish, $this->version('en'));
        // and a phone that has the old version learns it from the difference, not by guessing
        $delta = $this->getJson('/api/i18n/delta/tr?since=' . $before)->assertOk()->json();
        $this->assertFalse($delta['full']);
        $this->assertSame(['Goodbye' => 'وداعا'], (array) $delta['set']);
    }

    public function test_emptying_a_default_text_takes_it_away_from_the_languages_that_borrowed_it(): void
    {
        $this->assertSame('مع السلامة', $this->strings('tr')['Goodbye']);
        $before = $this->version('tr');

        TranslationWriter::save($this->key('Goodbye'), 'ar', '', TranslationValue::ORIGIN_MANUAL);

        $this->assertArrayNotHasKey('Goodbye', $this->strings('tr'));
        $this->assertSame($before + 1, $this->version('tr'));
    }

    public function test_a_change_that_leaves_the_bundle_as_it_was_does_not_move_the_version(): void
    {
        $before = $this->version('tr');
        // Welcome is tr's own text: changing the default's Welcome does not change what tr's phones show
        TranslationWriter::save($this->key('Welcome'), 'ar', 'مرحبا', TranslationValue::ORIGIN_MANUAL);

        $this->assertSame($before, $this->version('tr'));
    }

    public function test_choosing_another_default_moves_every_other_languages_version(): void
    {
        // tr gets every text, so it may become the default; ar then borrows what only tr has
        foreach (['Goodbye' => 'Gule gule', 'Untranslated' => 'Cevrilmemis'] as $text => $tr) {
            TranslationWriter::save($this->key($text), 'tr', $tr, TranslationValue::ORIGIN_MANUAL, null, null, null, false);
        }
        TranslationStats::recompute();
        $this->assertSame(['Goodbye' => 'مع السلامة', 'Welcome' => 'أهلا'], $this->strings('ar'));
        $before = $this->version('ar');

        Language::where('code', 'tr')->firstOrFail()->update(['is_default' => true]);

        $this->assertSame($before + 1, $this->version('ar'));
        $this->assertSame(['Goodbye' => 'مع السلامة', 'Untranslated' => 'Cevrilmemis', 'Welcome' => 'أهلا'], $this->strings('ar'));
    }

    public function test_the_gap_command_counts_what_is_still_empty_after_the_default_filled_in(): void
    {
        Artisan::call('i18n:default-gap', ['--json' => true]);
        $out = json_decode(Artisan::output(), true);
        $row = fn (string $code, int $scope) => collect($out['rows'])->first(fn ($r) => $r['language_code'] === $code && $r['scope'] === $scope);

        $this->assertSame('ar', $out['default']);
        // tr lacks Goodbye and Untranslated; the default has Goodbye, nobody has Untranslated
        $this->assertSame(['total' => 3, 'missing' => 2, 'filled_by_default' => 1, 'default_language_gap' => 1], array_intersect_key($row('tr', 1), array_flip(['total', 'missing', 'filled_by_default', 'default_language_gap'])));
        $this->assertSame(1, $row('ar', 1)['default_language_gap']);
        $this->assertSame(0, $row('en', 1)['default_language_gap']);
        // the panel and the content scopes have no key here, and are reported as 0 rather than left out
        $this->assertSame(0, $row('tr', 2)['default_language_gap']);
        $this->assertSame(0, $row('tr', 3)['default_language_gap']);

        $this->assertSame(0, Artisan::call('i18n:default-gap'));
        $this->assertStringContainsString('default_language_gap 1', Artisan::output());
    }

    private function value(TranslationKey $key, string $code, string $text): void
    {
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => $code, 'text' => $text, 'origin' => TranslationValue::ORIGIN_MANUAL, 'reviewed' => 1,
            'quarantined' => 0, 'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_cold_cache_does_not_move_a_version_the_change_did_not_touch(): void
    {
        $this->strings('tr');
        $before = $this->version('tr');
        \Illuminate\Support\Facades\Cache::flush();

        // tr has its own Welcome: the default's Welcome reaches nobody in tr
        TranslationWriter::save($this->key('Welcome'), 'ar', 'مرحبا', TranslationValue::ORIGIN_MANUAL);
        $this->assertSame($before, $this->version('tr'));

        // but a cold cache must not hide a change that does reach tr
        \Illuminate\Support\Facades\Cache::flush();
        TranslationWriter::save($this->key('Goodbye'), 'ar', 'وداعا', TranslationValue::ORIGIN_MANUAL);
        $this->assertSame($before + 1, $this->version('tr'));
        $this->assertSame('وداعا', $this->strings('tr')['Goodbye']);
    }

    public function test_saving_a_default_text_rebuilds_only_the_languages_it_reaches(): void
    {
        DB::table('languages')->insert(['code' => 'ru', 'name' => 'ru', 'native_name' => 'ru', 'direction' => 'LTR', 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Language::flushRegistry();
        $this->value($this->key('Goodbye'), 'ru', 'Poka');
        $this->strings('tr');
        $this->strings('ru');
        [$tr, $ru] = [$this->version('tr'), $this->version('ru')];

        $touched = [];
        DB::listen(function ($q) use (&$touched) {
            if (str_contains($q->sql, 'translation_values')) {
                $touched = array_merge($touched, array_filter($q->bindings, fn ($b) => in_array($b, ['tr', 'ru', 'en'], true)));
            }
        });

        // a text that is not in the app bundle at all (a panel text): no other language is read, none moves
        $panel = TranslationKey::query()->create([
            'kind' => 1, 'source' => 1, 'namespace' => null, 'group_name' => null, 'key_text' => 'Panel only', 'key_hash' => sha1('panel-only'),
            'scope_app' => 0, 'scope_panel' => 1, 'in_bundle' => 0, 'status' => 1, 'source_hash' => sha1('Panel only'),
        ]);
        TranslationWriter::save($panel, 'ar', 'للوحة', TranslationValue::ORIGIN_MANUAL);
        $this->assertSame([], $touched);
        $this->assertSame([$tr, $ru], [$this->version('tr'), $this->version('ru')]);

        // a text tr borrows and ru has of its own: only tr moves
        TranslationWriter::save($this->key('Goodbye'), 'ar', 'وداعا', TranslationValue::ORIGIN_MANUAL);
        $this->assertSame($tr + 1, $this->version('tr'));
        $this->assertSame($ru, $this->version('ru'));
        $this->assertSame('Poka', $this->strings('ru')['Goodbye']);
    }

    public function test_english_in_a_regional_form_is_never_completed_from_the_default(): void
    {
        DB::table('languages')->insert(['code' => 'en-GB', 'name' => 'en-GB', 'native_name' => 'en-GB', 'direction' => 'LTR', 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Language::flushRegistry();

        $this->assertSame([], \App\Support\I18n\AppBundle::build('en-GB'));
    }

    public function test_the_content_gap_is_an_empty_column_that_neither_the_language_nor_english_covers(): void
    {
        $make = function (string $name, ?string $column): TranslationKey {
            $id = DB::table('translation_keys')->insertGetId([
                'kind' => TranslationKey::KIND_CONTENT, 'source' => 4, 'key_text' => $name, 'key_hash' => sha1('content-' . $name), 'status' => 1,
                'source_text' => $column, 'source_hash' => sha1($name), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return TranslationKey::query()->findOrFail($id);
        };
        $make('has column', 'نص في العمود');
        $make('empty column', '');
        $make('blank column', "  \t ");
        $make('null column', null);
        $this->value($make('english covers', ''), 'en', 'English text');
        $this->value($make('language covers', ''), 'tr', 'Metin');

        Artisan::call('i18n:default-gap', ['--json' => true]);
        $rows = collect(json_decode(Artisan::output(), true)['rows'])->where('scope', 3)->keyBy('language_code');

        // 6 keys: tr has none of its own for 5 of them; the column fills 1 ('has column'), English 1, so 3 are empty for tr (empty, blank, null)
        $this->assertSame(6, $rows['tr']['total']);
        $this->assertSame(3, $rows['tr']['default_language_gap']);
        // ar is the default: its text is the column itself, so it is missing nothing; only English covers one of the empty columns for it
        $this->assertSame(0, $rows['ar']['missing']);
        $this->assertSame(4, $rows['ar']['default_language_gap']);
    }
}
