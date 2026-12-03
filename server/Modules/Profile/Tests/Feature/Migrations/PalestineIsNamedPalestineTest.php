<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Migrations;

use App\Support\I18n\ContentKeys;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Database\Seeders\WorldCountriesSeeder;
use Modules\Profile\PersonalData\Entities\Country;
use Tests\TestCase;

/**
 * Owner rule (KB, «Israel is not a country, there is Palestine only»): PS is Palestine in every language, never "the Palestinian territories".
 * The seeder names PS from our own list (ICU said «الأراضي الفلسطينية», "Palestinian Territories", 巴勒斯坦领土, Wilayah Palestina...), and the
 * migration 2026_11_30_100000 puts our names on the rows the old seeder wrote: only a value that is, whole, ICU's old name; never a hand edit;
 * nothing on a server whose PS row already says Palestine.
 */
final class PalestineIsNamedPalestineTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRATION = 'Modules/Profile/Database/Migrations/2026_11_30_100000_name_palestine_palestine_in_every_language.php';

    /** what ICU 72 calls PS: what the old seeder wrote */
    private const ICU72 = [
        'ar' => 'الأراضي الفلسطينية', 'en' => 'Palestinian Territories', 'es' => 'Territorios Palestinos', 'fa' => 'سرزمین‌های فلسطینی',
        'he' => 'השטחים הפלסטיניים', 'hi' => 'फ़िलिस्तीनी क्षेत्र', 'id' => 'Wilayah Palestina', 'ja' => 'パレスチナ自治区', 'ko' => '팔레스타인 지구',
        'ms' => 'Wilayah Palestin', 'nl' => 'Palestijnse gebieden', 'pl' => 'Terytoria Palestyńskie', 'pt' => 'Territórios palestinos',
        'pt-BR' => 'Territórios palestinos', 'ru' => 'Палестинские территории', 'tr' => 'Filistin Bölgeleri', 'uk' => 'Палестинські території',
        'ur' => 'فلسطینی خطے', 'zh-CN' => '巴勒斯坦领土', 'zh-TW' => '巴勒斯坦自治區',
    ];

    /** words of "territories / region / autonomous area" in the 20 languages: none may be in a name of PS */
    private const TERRITORY_WORDS = '/Territor|الأراضي|سرزمین|השטחים|क्षेत्र|Wilayah|自治区|自治區|领土|지구|gebieden|Terytoria|территор|територ|Bölgeleri|خطے/iu';

    /** @var list<string> */
    private array $reportsBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->reportsBefore = $this->reports();
    }

    protected function tearDown(): void
    {
        foreach (array_diff($this->reports(), $this->reportsBefore) as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /** @return list<string> */
    private function reports(): array
    {
        return glob(storage_path('app/oneoff') . '/palestine-names.*.json') ?: [];
    }

    private function migration(): object
    {
        return require base_path(self::MIGRATION);
    }

    /** the PS row with the given names (the one the server has, or a new one) */
    private function psRow(string $ar, string $en, ?array $translations): int
    {
        $values = ['name' => $ar, 'e_name' => $en, 'translations' => $translations === null ? null : json_encode($translations, JSON_UNESCAPED_UNICODE)];
        $id = DB::table('countries')->where('iso', 'PS')->orderBy('id')->value('id');
        if ($id !== null) {
            DB::table('countries')->where('id', $id)->update($values);

            return (int) $id;
        }

        return (int) DB::table('countries')->insertGetId($values + [
            'iso' => 'PS', 'iso3' => 'PSE', 'phone_code' => '+970', 'language' => '', 'continent_name' => '', 'e_continent_name' => '',
            'flag' => '', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function row(int $id): object
    {
        return DB::table('countries')->where('id', $id)->first(['name', 'e_name', 'translations']);
    }

    public function test_the_seeder_names_palestine_palestine_in_every_language(): void
    {
        $id = $this->psRow('', '', null);   // blank: the seeder fills a blank name and every language with no name yet

        (new WorldCountriesSeeder())->run();

        $row = $this->row($id);
        $names = json_decode((string) $row->translations, true);
        $this->assertSame('فلسطين', $row->name);
        $this->assertSame('Palestine', $row->e_name);
        foreach (Country::NAME_LOCALES as $locale) {
            $this->assertSame(WorldCountriesSeeder::FIXED_NAMES['PS'][$locale], $names[$locale] ?? null, "the name of PS in {$locale}");
            $this->assertDoesNotMatchRegularExpression(self::TERRITORY_WORDS, (string) ($names[$locale] ?? ''), "the name of PS in {$locale}");
        }
        $this->assertDoesNotMatchRegularExpression(self::TERRITORY_WORDS, $row->name . ' ' . $row->e_name);
    }

    public function test_the_fixed_list_has_every_language_and_no_territory_word(): void
    {
        $this->assertSame(Country::NAME_LOCALES, array_keys(WorldCountriesSeeder::FIXED_NAMES['PS']));
        foreach (WorldCountriesSeeder::FIXED_NAMES['PS'] as $locale => $name) {
            $this->assertDoesNotMatchRegularExpression(self::TERRITORY_WORDS, $name, $locale);
        }
        $this->assertSame('巴勒斯坦', WorldCountriesSeeder::FIXED_NAMES['PS']['zh-CN']);
        $this->assertSame('Palestina', WorldCountriesSeeder::FIXED_NAMES['PS']['id']);
    }

    public function test_icu_names_become_palestine_and_a_hand_edit_stays(): void
    {
        $names = self::ICU72;
        $names['tr'] = 'Filistin Devleti';   // somebody typed this one: not ICU's, kept
        $id = $this->psRow(self::ICU72['ar'], self::ICU72['en'], $names);

        $this->migration()->up();

        $row = $this->row($id);
        $now = json_decode((string) $row->translations, true);
        $this->assertSame('فلسطين', $row->name);
        $this->assertSame('Palestine', $row->e_name);
        foreach (self::ICU72 as $locale => $old) {
            $expected = $locale === 'tr' ? 'Filistin Devleti' : WorldCountriesSeeder::FIXED_NAMES['PS'][$locale];
            $this->assertSame($expected, $now[$locale], $locale);
        }
        $this->assertCount(1, array_diff($this->reports(), $this->reportsBefore), 'one file of the old values, written before the change');

        // again: nothing left to change, no second file
        $this->migration()->up();
        $this->assertCount(1, array_diff($this->reports(), $this->reportsBefore));
        $this->assertEquals($row, $this->row($id));
    }

    public function test_a_row_that_already_says_palestine_is_not_touched(): void
    {
        // the client servers: id 18, «فلسطين / Palestine» in name, e_name and translations ar/en
        $id = $this->psRow('فلسطين', 'Palestine', ['ar' => 'فلسطين', 'en' => 'Palestine']);
        $before = $this->row($id);

        $this->migration()->up();

        $this->assertEquals($before, $this->row($id));
        $this->assertSame([], array_values(array_diff($this->reports(), $this->reportsBefore)), 'nothing changed, no file');
    }

    public function test_the_text_columns_change_only_on_a_whole_match_and_down_puts_everything_back(): void
    {
        $id = $this->psRow(self::ICU72['ar'], self::ICU72['en'], self::ICU72);
        $user = \App\Models\User::factory()->create();
        $whole = DB::table('profiles')->insertGetId(['user_id' => $user->id, 'country' => 'الأراضي الفلسطينية', 'created_at' => now(), 'updated_at' => now()]);
        $part = DB::table('profiles')->insertGetId(['user_id' => $user->id, 'country' => 'Gaza, Palestinian Territories', 'created_at' => now(), 'updated_at' => now()]);
        $zh = DB::table('profiles')->insertGetId(['user_id' => $user->id, 'country' => '巴勒斯坦领土', 'created_at' => now(), 'updated_at' => now()]);
        $before = $this->row($id);

        $this->migration()->up();

        $this->assertSame('فلسطين', DB::table('profiles')->where('id', $whole)->value('country'));
        $this->assertSame('Gaza, Palestinian Territories', DB::table('profiles')->where('id', $part)->value('country'), 'part of a value is never replaced');
        $this->assertSame('巴勒斯坦', DB::table('profiles')->where('id', $zh)->value('country'));

        $this->migration()->down();

        $this->assertSame('الأراضي الفلسطينية', DB::table('profiles')->where('id', $whole)->value('country'));
        $this->assertSame('巴勒斯坦领土', DB::table('profiles')->where('id', $zh)->value('country'));
        $after = $this->row($id);
        $this->assertSame($before->name, $after->name);
        $this->assertSame($before->e_name, $after->e_name);
        $this->assertEquals(json_decode((string) $before->translations, true), json_decode((string) $after->translations, true));
    }

    public function test_the_translation_page_copy_follows(): void
    {
        $id = $this->psRow(self::ICU72['ar'], self::ICU72['en'], self::ICU72);
        $key = ContentKeys::ensure('countries', $id, 'translations', self::ICU72['en'], 'profile');
        DB::table('translation_values')->where('key_id', $key->id)->delete();
        foreach (['ar' => self::ICU72['ar'], 'tr' => 'Filistin Devleti'] as $code => $text) {
            DB::table('translation_values')->insert(['key_id' => $key->id, 'language_code' => $code, 'text' => $text, 'origin' => 2, 'reviewed' => 1, 'quarantined' => 0,
                'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->migration()->up();

        $this->assertSame('Palestine', DB::table('translation_keys')->where('id', $key->id)->value('source_text'));
        $this->assertSame('فلسطين', DB::table('translation_values')->where('key_id', $key->id)->where('language_code', 'ar')->value('text'));
        $this->assertSame('Filistin Devleti', DB::table('translation_values')->where('key_id', $key->id)->where('language_code', 'tr')->value('text'), 'a hand-written value stays');
    }
}
