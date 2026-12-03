<?php

declare(strict_types=1);

namespace Modules\WordFilter\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The migration that splits the old rows ({code: word} in `word`) into one row per (language, word): every word kept, a key in
 * capitals read as its language, the same word twice in a language one row (active when any was), no row ever removed, a run that stops
 * in the middle of a row losing nothing, and a second run changing nothing.
 */
final class OneWordPerLanguageMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private const FILE = 'Modules/WordFilter/Database/Migrations/2026_11_21_100000_one_word_per_language_in_sensitive_words.php';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('sensitive_words')->delete();
    }

    private function old(array $word, int $active = 1, string $replacement = '***'): int
    {
        return (int) DB::table('sensitive_words')->insertGetId([
            'word' => json_encode($word, JSON_UNESCAPED_UNICODE), 'replacement' => $replacement, 'is_active' => $active,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function migrate(): void
    {
        (require base_path(self::FILE))->up();
    }

    /** @return list<string> "lang:term:active" of every split row, sorted */
    private function lists(): array
    {
        $rows = DB::table('sensitive_words')->whereNotNull('lang')->get(['lang', 'term', 'is_active'])
            ->map(fn ($r) => $r->lang . ':' . $r->term . ':' . (int) $r->is_active)->sort()->values()->all();

        return $rows;
    }

    public function test_a_row_of_three_languages_becomes_three_rows_with_its_replacement_and_switch(): void
    {
        $id = $this->old(['en' => 'badone', 'ar' => 'سيئة', 'hi' => 'बुरा'], 0, '###');

        $this->migrate();

        $this->assertSame(['ar:سيئة:0', 'en:badone:0', 'hi:बुरा:0'], $this->lists());
        $this->assertSame(['###'], DB::table('sensitive_words')->distinct()->pluck('replacement')->all());
        $this->assertContains(DB::table('sensitive_words')->where('id', $id)->value('lang'), ['en', 'ar', 'hi'], 'the row keeps one of its words (the database orders the keys of a JSON object its own way)');
        $this->assertNotNull(DB::table('sensitive_words')->where('id', $id)->value('word'), 'and the old column as it was');
    }

    public function test_the_same_word_twice_in_a_language_is_one_row_active_when_any_was_and_no_row_is_removed(): void
    {
        $this->old(['en' => 'Twice'], 0);
        $second = $this->old(['en' => 'twice'], 1, '###');
        $this->old(['en' => 'twice', 'ar' => 'مرة'], 0);

        $this->migrate();

        $this->assertSame(['ar:مرة:0', 'en:Twice:1'], $this->lists());
        $kept = DB::table('sensitive_words')->find($second);
        $this->assertNotNull($kept, 'a row whose words are all held elsewhere stays');
        $this->assertSame([null, '###'], [$kept->lang, $kept->replacement], 'as it was: in no list, its replacement and word untouched');
        $this->assertSame(['en' => 'twice'], json_decode((string) $kept->word, true));
    }

    public function test_a_language_key_in_capitals_is_the_language(): void
    {
        $this->old(['EN' => 'shouted', 'Ar' => 'عالي']);

        $this->migrate();

        $this->assertSame(['ar:عالي:1', 'en:shouted:1'], $this->lists());
    }

    public function test_a_run_that_stops_in_the_middle_of_a_row_loses_no_word_and_the_next_run_finishes_it(): void
    {
        $id = $this->old(['en' => 'halfa', 'ar' => 'نصف', 'hi' => 'आधा']);
        // the run stops at the row's second new row: the first one is written already, so only the transaction takes it back
        $stop = true;
        $inserts = 0;
        DB::connection()->beforeExecuting(function (string $query) use (&$stop, &$inserts) {
            if ($stop && str_starts_with(strtolower(ltrim($query)), 'insert into `sensitive_words`') && ++$inserts === 2) {
                throw new \RuntimeException('the run stops here');
            }
        });

        try {
            $this->migrate();
            $this->fail('the run was meant to stop');
        } catch (\RuntimeException $e) {
            $this->assertSame('the run stops here', $e->getMessage());
        }
        $row = DB::table('sensitive_words')->find($id);
        $this->assertNull($row->lang, 'the row is as it was, so it is read again');
        $this->assertSame(['ar' => 'نصف', 'en' => 'halfa', 'hi' => 'आधा'], collect(json_decode((string) $row->word, true))->sortKeys()->all());
        $this->assertSame(1, DB::table('sensitive_words')->count(), 'and nothing half-written is left');

        $stop = false;
        $this->migrate();

        $this->assertSame(['ar:نصف:1', 'en:halfa:1', 'hi:आधा:1'], $this->lists());
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->old(['en' => 'once', 'ar' => 'مرة']);
        $this->migrate();
        $before = DB::table('sensitive_words')->orderBy('id')->get()->toArray();

        $this->migrate();

        $this->assertEquals($before, DB::table('sensitive_words')->orderBy('id')->get()->toArray());
    }
}
