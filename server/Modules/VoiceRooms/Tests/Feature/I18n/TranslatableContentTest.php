<?php

namespace Modules\VoiceRooms\Tests\Feature\I18n;

use Tests\Feature\I18n\I18nFixtures;

use App\Models\Concerns\TranslatableContent;
use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Support\I18n\ContentKeys;
use App\Support\I18n\Translated;
use App\Support\I18n\TranslationText;
use App\Support\I18n\TranslationWriter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * I18N-4: the content engine, on a real table that has the duplicated-language-column shape the feature exists to retire
 * (room_categories: name_ar + name_en). The mirror column is name_en; the default language is English.
 */
class TranslatableContentTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0], ['tr', 1, 0]]);
        DB::table('translation_keys')->delete();
        DB::table('room_categories')->delete();
        config(['i18n.content_tables.room_categories' => ['name_ar', 'name_en']]);
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    private function model(array $attributes = []): Model
    {
        $m = new class extends Model {
            use TranslatableContent;

            protected $table = 'room_categories';

            protected $guarded = [];

            protected function translatableFields(): array
            {
                return ['name_en' => ['max_length' => 80]];
            }
        };

        return $attributes === [] ? $m : $m->newQuery()->create($attributes);
    }

    private function key(Model $row, string $field = 'name_en'): ?TranslationKey
    {
        return TranslationKey::where('kind', 2)->where('key_hash', ContentKeys::hash($row->getTable(), $row->getKey(), $field))->first();
    }

    public function test_creating_a_row_writes_its_key_with_the_default_text_as_source_and_no_value_for_the_default_language(): void
    {
        $row = $this->model(['name' => 'x', 'name_en' => 'Gold Frame', 'name_ar' => 'إطار ذهبي']);

        $key = $this->key($row);
        $this->assertSame(['Gold Frame', 'room_categories', (string) $row->id, 'name_en'], [$key->source_text, $key->ref_table, (string) $key->ref_id, $key->ref_field]);
        $this->assertSame(TranslationText::sourceHash('Gold Frame'), $key->source_hash);
        $this->assertSame(0, TranslationValue::count(), 'the default language lives in the column only');
    }

    public function test_changing_the_column_moves_the_source_and_the_translations_turn_stale_by_themselves(): void
    {
        $row = $this->model(['name' => 'x', 'name_en' => 'Gold Frame']);
        $ar = TranslationWriter::save($this->key($row), 'ar', 'إطار ذهبي', TranslationValue::ORIGIN_MANUAL);

        $row->update(['name_en' => 'Golden Frame']);

        $this->assertSame('Golden Frame', $this->key($row)->source_text);
        $this->assertNotSame($this->key($row)->source_hash, $ar->fresh()->source_hash, 'stale is computed from the hashes: the translation row was not rewritten');
        $this->assertSame('إطار ذهبي', $ar->fresh()->text);
    }

    public function test_saving_something_else_does_not_touch_the_translation_tables(): void
    {
        $row = $this->model(['name' => 'x', 'name_en' => 'Gold Frame']);
        $queries = 0;
        DB::listen(function ($q) use (&$queries) {
            if (str_contains($q->sql, 'translation_')) {
                $queries++;
            }
        });

        $row->update(['name' => 'renamed', 'sort' => 5]);

        $this->assertSame(0, $queries);
    }

    public function test_deleting_a_row_retires_its_key_and_keeps_the_translations(): void
    {
        $row = $this->model(['name' => 'x', 'name_en' => 'Gold Frame']);
        TranslationWriter::save($this->key($row), 'ar', 'إطار ذهبي', TranslationValue::ORIGIN_MANUAL);

        $row->delete();

        $this->assertSame(TranslationKey::STATUS_ORPHAN, $this->key($row)->status);
        $this->assertSame(1, TranslationValue::count());
    }

    public function test_the_key_records_the_latest_committed_text_not_what_this_instance_wrote(): void
    {
        // another process commits a newer text between this save's UPDATE and its key write: the key must follow the table
        $writes = [];
        $m = new class extends Model {
            use TranslatableContent;

            protected $table = 'room_categories';

            protected $guarded = [];

            public static array $log = [];

            protected static function boot()
            {
                static::created(function ($model) {
                    // registered before the trait's own handler, so it runs first
                    DB::table('room_categories')->where('id', $model->id)->update(['name_en' => 'written by someone else']);
                });
                parent::boot();
            }

            protected function translatableFields(): array
            {
                return ['name_en' => []];
            }
        };

        $row = $m->newQuery()->create(['name' => 'x', 'name_en' => 'mine']);

        $this->assertSame('written by someone else', TranslationKey::where('ref_id', $row->id)->value('source_text'));
    }

    public function test_two_saves_of_one_row_leave_one_key_with_the_last_text(): void
    {
        $row = $this->model(['name' => 'x', 'name_en' => 'one']);
        $other = $this->model()->newQuery()->find($row->id);

        $row->update(['name_en' => 'two']);
        $other->update(['name_en' => 'three']);   // a stale instance saving later

        $this->assertSame(1, TranslationKey::where('ref_id', $row->id)->count());
        $this->assertSame('three', $this->key($row)->source_text);
    }

    public function test_translated_of_follows_the_reader_then_the_default_then_english(): void
    {
        $row = $this->model(['name' => 'x', 'name_en' => 'Gold Frame']);
        TranslationWriter::save($this->key($row), 'ar', 'إطار ذهبي', TranslationValue::ORIGIN_MANUAL);

        $this->assertSame('إطار ذهبي', Translated::of($row, 'name_en', 'ar'));
        $this->assertSame('Gold Frame', Translated::of($row, 'name_en', 'en'), 'the default language is the column');
        $this->assertSame('Gold Frame', Translated::of($row, 'name_en', 'tr'), 'no turkish text: the default answers');
        $this->assertSame('Gold Frame', Translated::of($row, 'name_en', '../x'), 'a hostile locale is the default');
    }

    public function test_translated_skips_quarantined_text_and_returns_raw_text(): void
    {
        $row = $this->model(['name' => 'x', 'name_en' => 'Gold <b>Frame</b>']);
        $value = TranslationWriter::save($this->key($row), 'ar', 'إطار <b>ذهبي</b>', TranslationValue::ORIGIN_MANUAL);

        $this->assertSame('إطار <b>ذهبي</b>', Translated::of($row, 'name_en', 'ar'), 'raw: the caller escapes');

        $value->update(['quarantined' => 1]);
        $this->assertSame('Gold <b>Frame</b>', Translated::of($row, 'name_en', 'ar'));
    }

    public function test_many_costs_one_lookup_for_any_number_of_rows(): void
    {
        $rows = [];
        foreach (range(1, 12) as $i) {
            $rows[] = $r = $this->model(['name' => "x{$i}", 'name_en' => "Item {$i}"]);
            TranslationWriter::save($this->key($r), 'ar', "عنصر {$i}", TranslationValue::ORIGIN_MANUAL);
        }
        $selects = 0;
        DB::listen(function ($q) use (&$selects) {
            if (str_contains($q->sql, 'translation_values')) {
                $selects++;
            }
        });

        $out = Translated::many($rows, 'name_en', 'ar');

        $this->assertSame('عنصر 7', $out[$rows[6]->id]);
        $this->assertSame(1, $selects);
    }

    public function test_fold_columns_dry_run_writes_nothing_then_apply_keeps_every_text_and_is_idempotent(): void
    {
        $a = $this->model(['name' => 'a', 'name_en' => 'Gold Frame', 'name_ar' => 'إطار ذهبي']);
        $b = $this->model(['name' => 'b', 'name_en' => 'Silver', 'name_ar' => null]);
        $c = $this->model(['name' => 'c', 'name_en' => 'Plain', 'name_ar' => '<script>alert(1)</script>عادي']);
        DB::table('translation_keys')->delete();   // as if these rows predate the feature
        $args = ['table' => 'room_categories', '--map' => ['name_ar=ar', 'name_en=en'], '--default' => 'name_en'];

        $this->artisan('i18n:fold-columns', $args)->expectsOutputToContain('DRY RUN')->assertExitCode(0);
        $this->assertSame([0, 0], [TranslationKey::count(), TranslationValue::count()]);

        $this->artisan('i18n:fold-columns', $args + ['--apply' => true])->assertExitCode(0);
        $this->assertSame(3, TranslationKey::count());
        $this->assertSame('إطار ذهبي', TranslationValue::where('language_code', 'ar')->where('key_id', $this->key($a)->id)->value('text'));
        $this->assertNull(TranslationValue::where('key_id', $this->key($b)->id)->first(), 'no arabic text, nothing to fold');
        $this->assertNull(TranslationValue::where('key_id', $this->key($c)->id)->first(), 'the hostile text was refused, not folded');

        $rows = DB::table('room_categories')->orderBy('id')->get(['name_en', 'name_ar'])->map(fn ($r) => [$r->name_en, $r->name_ar])->all();
        $this->assertSame([['Gold Frame', 'إطار ذهبي'], ['Silver', null], ['Plain', '<script>alert(1)</script>عادي']], $rows, 'no column was changed');

        $this->artisan('i18n:fold-columns', $args + ['--apply' => true])->assertExitCode(0);
        $this->assertSame([3, 1], [TranslationKey::count(), TranslationValue::count()], 'running it again adds nothing');
    }

    public function test_fold_columns_does_not_overwrite_a_translation_somebody_already_wrote(): void
    {
        $a = $this->model(['name' => 'a', 'name_en' => 'Gold Frame', 'name_ar' => 'قديم']);
        TranslationWriter::save($this->key($a), 'ar', 'الجديد المحرَّر', TranslationValue::ORIGIN_MANUAL);

        $this->artisan('i18n:fold-columns', ['table' => 'room_categories', '--map' => ['name_ar=ar', 'name_en=en'], '--default' => 'name_en', '--apply' => true])
            ->expectsOutputToContain('DIFFERENT')->assertExitCode(0);

        $this->assertSame('الجديد المحرَّر', TranslationValue::where('language_code', 'ar')->value('text'));
    }

    public function test_fold_columns_only_touches_tables_and_columns_an_owner_declared(): void
    {
        config(['i18n.content_tables' => []]);
        $this->artisan('i18n:fold-columns', ['table' => 'room_categories', '--map' => ['name_ar=ar', 'name_en=en'], '--default' => 'name_en'])->assertExitCode(1);

        config(['i18n.content_tables' => ['users' => ['name']]]);
        $this->artisan('i18n:fold-columns', ['table' => 'users', '--map' => ['password=ar', 'name=en'], '--default' => 'name'])->assertExitCode(1);

        config(['i18n.content_tables' => ['room_categories' => ['name_en']]]);
        $this->artisan('i18n:fold-columns', ['table' => 'room_categories', '--map' => ['name_ar=ar', 'name_en=en'], '--default' => 'name_en'])->assertExitCode(1);
    }

    public function test_fold_columns_refuses_what_it_cannot_do_safely(): void
    {
        $this->artisan('i18n:fold-columns', ['table' => 'room_categories; drop', '--map' => ['name_ar=ar', 'name_en=en'], '--default' => 'name_en'])->assertExitCode(1);
        $this->artisan('i18n:fold-columns', ['table' => 'room_categories', '--map' => ['nope=ar', 'name_en=en'], '--default' => 'name_en'])->assertExitCode(1);
        $this->artisan('i18n:fold-columns', ['table' => 'room_categories', '--map' => ['name_ar=zz', 'name_en=en'], '--default' => 'name_en'])->assertExitCode(1);
        $this->artisan('i18n:fold-columns', ['table' => 'room_categories', '--map' => ['name_ar=ar', 'name_en=en'], '--default' => 'name'])->assertExitCode(1);
    }

    public function test_rebase_default_moves_the_texts_and_makes_the_other_translations_stale(): void
    {
        $a = $this->model(['name' => 'a', 'name_en' => 'Gold Frame']);
        $b = $this->model(['name' => 'b', 'name_en' => 'No arabic yet']);
        TranslationWriter::save($this->key($a), 'ar', 'إطار ذهبي', TranslationValue::ORIGIN_MANUAL);
        $tr = TranslationWriter::save($this->key($a), 'tr', 'Altın çerçeve', TranslationValue::ORIGIN_MANUAL);

        $this->artisan('i18n:rebase-default', ['from' => 'en', 'to' => 'ar'])->expectsOutputToContain('DRY RUN')->assertExitCode(0);
        $this->assertSame('Gold Frame', DB::table('room_categories')->where('id', $a->id)->value('name_en'));

        $this->artisan('i18n:rebase-default', ['from' => 'en', 'to' => 'ar', '--apply' => true])->assertExitCode(0);

        $this->assertSame('إطار ذهبي', DB::table('room_categories')->where('id', $a->id)->value('name_en'), 'the arabic text is now the column');
        $this->assertSame('Gold Frame', TranslationValue::where('key_id', $this->key($a)->id)->where('language_code', 'en')->value('text'), 'the old default became english\'s translation');
        $this->assertNull(TranslationValue::where('key_id', $this->key($a)->id)->where('language_code', 'ar')->first(), 'the new default is a column, not a value');
        $this->assertNotSame($this->key($a)->source_hash, $tr->fresh()->source_hash, 'the turkish text was translated from the old source: stale');
        $this->assertSame('No arabic yet', DB::table('room_categories')->where('id', $b->id)->value('name_en'), 'a row with no text in the new language is left as it is');
    }

    public function test_rebase_default_refuses_unknown_or_equal_languages(): void
    {
        $this->artisan('i18n:rebase-default', ['from' => 'en', 'to' => 'zz'])->assertExitCode(1);
        $this->artisan('i18n:rebase-default', ['from' => 'en', 'to' => 'en'])->assertExitCode(1);
    }
}
