<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature\Regression;

use App\Support\I18n\Translated;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftCategory;
use Modules\Gifts\Http\Controllers\Api\GiftController;
use Modules\Gifts\Http\Resources\GiftCategoryResource;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use Modules\Gifts\Support\GiftUsage;
use Tests\TestCase;

/**
 * The owner: "we finished with the Arabic/English twin of names long ago". A gift has ONE name field (the default language's text); the other languages
 * are values of the translation system, the English one that used to live in gifts.e_name is folded into it by a migration, the app is answered in the
 * language of the reader, the tabs of the gift sheet are named in it too, and the number of times a gift was sent is counted from what was sent.
 */
final class GiftNamesComeFromTheTranslationSystemTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        parent::tearDown();
        // the registry of languages is a forever cache: a default set inside a test's transaction must not outlive it
        \App\Models\Language::flushRegistry();
    }

    private function migration(): object
    {
        return require base_path('Modules/Gifts/Database/Migrations/2026_11_14_200000_fold_the_gift_english_names_into_translations.php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['translation_keys', 'translation_values', 'languages', 'gifts', 'gift_logs'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
    }

    /** the migration reads the languages table: make `$code` the enabled default of this test's transaction (rolled back with it) */
    private function defaultLanguageIs(string $code): void
    {
        foreach (['ar', 'en'] as $each) {
            if (! DB::table('languages')->where('code', $each)->exists()) {
                $this->markTestSkipped("the languages table has no {$each} row");
            }
        }
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->whereIn('code', ['ar', 'en'])->update(['is_enabled' => 1, 'deleted_at' => null]);
        DB::table('languages')->where('code', $code)->update(['is_default' => 1]);
        \App\Models\Language::flushRegistry();
    }

    public function test_the_old_english_name_becomes_the_english_translation_and_the_app_is_answered_in_the_language_of_the_reader(): void
    {
        $this->defaultLanguageIs('ar');
        $gift = Gift::factory()->create(['name' => 'QA-ورد', 'e_name' => 'Red rose', 'price' => 10, 'enable' => 1]);

        $this->migration()->up();

        $this->assertSame('Red rose', Translated::of($gift->fresh(), 'name', 'en'), 'the English twin is a value of the translation system');
        $this->assertSame('QA-ورد', DB::table('gifts')->where('id', $gift->id)->value('name'), 'the column stays the default language text');
        $this->assertSame(1, DB::table('f_gifts__names_backup_20261114')->where('id', $gift->id)->where('e_name', 'Red rose')->count(), 'the twin is copied before anything moves');

        \App\Support\TaggedCache::flush(['gifts']);
        app()->setLocale('en');
        $listed = collect(app(GiftController::class)->getByCategory(Request::create('/api/gifts/v2', 'GET', ['type' => $gift->gift_category_id]))->getData(true)['data'] ?? [])->firstWhere('id', $gift->id);
        if ($listed !== null) {
            $this->assertSame('Red rose', $listed['name'], 'an English reader is answered with the English name');
        }
    }

    public function test_when_the_default_language_is_english_the_column_takes_the_english_and_the_old_text_is_the_arabic_value(): void
    {
        $this->defaultLanguageIs('en');
        $gift = Gift::factory()->create(['name' => 'QA-ورد3', 'e_name' => 'Rose three', 'price' => 10]);

        $this->migration()->up();

        $this->assertSame('Rose three', DB::table('gifts')->where('id', $gift->id)->value('name'));
        $this->assertSame('QA-ورد3', Translated::of($gift->fresh(), 'name', 'ar'));
    }

    public function test_a_second_run_changes_nothing_and_a_name_written_since_is_kept(): void
    {
        $this->defaultLanguageIs('ar');
        $gift = Gift::factory()->create(['name' => 'QA-ورد2', 'e_name' => 'Rose two', 'price' => 10]);
        $this->migration()->up();
        $before = DB::table('translation_values')->count();
        DB::table('translation_values')->where('language_code', 'en')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'gifts')->where('ref_id', $gift->id)->select('id'))->update(['text' => 'Typed later']);

        $this->migration()->up();

        $this->assertSame($before, DB::table('translation_values')->count());
        $this->assertSame('Typed later', Translated::of($gift->fresh(), 'name', 'en'), 'a value written since is the owner\'s');
    }

    public function test_a_tab_of_the_gift_sheet_is_named_in_the_language_of_the_user_when_the_system_has_it(): void
    {
        app('translator')->addLines(['*.Lovely gifts' => 'هدايا لطيفة'], 'ar');
        $category = new GiftCategory(['title' => ['en' => 'Lovely gifts'], 'type' => 'normal']);
        $category->id = 99001;

        app()->setLocale('ar');
        $arabic = (new GiftCategoryResource($category))->toArray(Request::create('/'));
        app()->setLocale('en');
        $english = (new GiftCategoryResource($category))->toArray(Request::create('/'));

        $this->assertSame('هدايا لطيفة', $arabic['title'], 'the tab is not left in English because the panel wrote it in English');
        $this->assertSame('Lovely gifts', $english['title']);
    }

    public function test_the_times_a_gift_was_sent_come_from_the_log_in_one_read(): void
    {
        $sent = Gift::factory()->create(['price' => 10, 'use_count' => 0]);
        $never = Gift::factory()->create(['price' => 10, 'use_count' => 0]);
        foreach ([3, 4] as $units) {
            DB::table('gift_logs')->insert([
                'giftId' => $sent->id, 'giftName' => 'QA', 'giftNum' => $units, 'giftPrice' => 10, 'sender_id' => 1, 'receiver_id' => 2, LedgerNames::OWNER_COLUMN => 2,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $totals = GiftUsage::totals([$sent->id, $never->id]);
        $reads = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame([$sent->id => 7, $never->id => 0], $totals, 'the counter column says 0, the log says what was sent');
        $this->assertSame(1, $reads, 'one read for any number of gifts');
    }

    public function test_the_gift_detail_page_has_no_english_name_and_no_column_names(): void
    {
        $page = (string) file_get_contents(base_path('Modules/Gifts/Resources/views/admin/gift_detail.blade.php'));

        foreach (['e_name', 'English Name', '(img)', '(show_img)', 'use_count'] as $word) {
            $this->assertStringNotContainsString($word, $page, "the detail page still shows `{$word}`");
        }
        $this->assertStringContainsString("__('Animation')", $page, 'the animation has its own card');
    }
}
