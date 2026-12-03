<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Migrations;

use App\Support\I18n\ContentKeys;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * countries.name / e_name held a country's name in two languages beside the `translations` map. The migration copies them into the map where it
 * has no entry, writes the translation keys and values, and loses nothing (a backup of every row, an entry somebody wrote is kept).
 */
final class FoldCountryNameCopiesTest extends TestCase
{
    use DatabaseTransactions;

    private const BACKUP = 'f_profile__countries_names_backup_20261113';

    private function migration(): object
    {
        return require base_path('Modules/Profile/Database/Migrations/2026_11_13_100000_fold_the_country_name_copies_into_translations.php');
    }

    private function old(string $iso, string $ar, string $en, ?array $translations): int
    {
        return DB::table('countries')->insertGetId([
            'name' => $ar, 'e_name' => $en, 'iso' => $iso, 'iso3' => $iso . 'X', 'phone_code' => '+1', 'language' => '', 'continent_name' => '', 'e_continent_name' => '',
            'flag' => '', 'status' => 1, 'translations' => $translations === null ? null : json_encode($translations, JSON_UNESCAPED_UNICODE),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_country_with_only_the_two_old_columns_gets_both_languages_in_the_map_and_its_key(): void
    {
        $id = $this->old('ZQ', 'زدلاند', 'Zedland', null);

        $this->migration()->up();

        $map = json_decode((string) DB::table('countries')->where('id', $id)->value('translations'), true);
        $this->assertSame('زدلاند', $map['ar']);
        $this->assertSame('Zedland', $map['en']);
        $key = DB::table('translation_keys')->where('kind', 2)->where('key_hash', ContentKeys::hash('countries', $id, 'translations'))->first();
        $this->assertNotNull($key, 'the key the other languages are translated against');
        $this->assertSame('Zedland', $key->source_text);
        $this->assertSame(1, DB::table('translation_values')->where('key_id', $key->id)->where('language_code', 'ar')->count(), 'the Arabic copy is a translation value too');
    }

    /** the translation values are written only for languages the server has: the test adds the one it needs */
    private function language(string $code): void
    {
        if (! DB::table('languages')->where('code', $code)->exists()) {
            DB::table('languages')->insert(['code' => $code, 'name' => $code, 'native_name' => $code, 'direction' => 'LTR', 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            \App\Models\Language::flushRegistry();
        }
    }

    public function test_a_column_that_differs_from_the_entry_wins_because_it_was_written_later(): void
    {
        $id = $this->old('ZT', 'قديم', 'Old', ['ar' => 'قديم', 'en' => 'Old']);
        $this->migration()->up();

        // somebody edits the old columns after the fold (an old caller, a seeder): the next run must not throw that edit away
        DB::table('countries')->where('id', $id)->update(['name' => 'جديد', 'e_name' => 'Newer']);
        $this->migration()->up();

        $map = json_decode((string) DB::table('countries')->where('id', $id)->value('translations'), true);
        $this->assertSame('جديد', $map['ar']);
        $this->assertSame('Newer', $map['en']);
        $source = DB::table('translation_keys')->where('key_hash', ContentKeys::hash('countries', $id, 'translations'))->value('source_text');
        $this->assertSame('Newer', $source, 'the key the other languages are translated from follows it');
    }

    public function test_a_column_that_differs_from_its_entry_is_counted_as_missing(): void
    {
        $id = $this->old('ZU', 'قديم', 'Old', null);
        $migration = $this->migration();
        $migration->up();
        $missing = new \ReflectionMethod($migration, 'missing');
        $missing->setAccessible(true);
        $before = $missing->invoke($migration);

        // the map holds a text that is not the column's (an empty entry is not the only way to lose a text)
        DB::table('countries')->where('id', $id)->update(['translations' => json_encode(['ar' => 'غيره', 'en' => 'Else'], JSON_UNESCAPED_UNICODE)]);

        $this->assertSame($before + 2, $missing->invoke($migration), 'both names differ from the backup: counted');
    }

    public function test_a_language_that_has_no_column_is_kept_and_becomes_a_value(): void
    {
        $this->language('tr');
        $id = $this->old('ZR', 'عربي', 'English', ['tr' => 'Yeni']);

        $this->migration()->up();

        $map = json_decode((string) DB::table('countries')->where('id', $id)->value('translations'), true);
        ksort($map);
        $this->assertSame(['ar' => 'عربي', 'en' => 'English', 'tr' => 'Yeni'], $map);
        $keyId = DB::table('translation_keys')->where('key_hash', ContentKeys::hash('countries', $id, 'translations'))->value('id');
        $this->assertSame('Yeni', DB::table('translation_values')->where('key_id', $keyId)->where('language_code', 'tr')->value('text'));
    }

    public function test_every_row_is_in_the_backup_and_a_second_run_changes_nothing(): void
    {
        $id = $this->old('ZS', 'س', 'Zs', null);

        $this->migration()->up();
        $values = DB::table('translation_values')->count();
        $this->migration()->up();

        $this->assertTrue(Schema::hasTable(self::BACKUP));
        $row = DB::table(self::BACKUP)->where('id', $id)->first();
        $this->assertSame('Zs', $row->e_name);
        $this->assertNull($row->translations, 'the copy is of the row as it was before');
        $this->assertSame($values, DB::table('translation_values')->count());
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $id)->count());
    }
}
