<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `success` (ar) and `uid` (en) changed in resources/lang, but the importer keeps what the database holds. The migration moves a row only while it
 * still holds the old default exactly and came from the file import; an administrator's text stays.
 */
final class BaseTextsSuccessAndUidFollowTheirFilesTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_11_11_000800_base_texts_success_and_uid_follow_their_files.php';

    /** @var array<string, array{id: int, text: string, origin: int}> */
    private array $saved = [];

    /** @var list<int> keys this test made, each with its value (the value goes with the key) */
    private array $madeKeys = [];

    private function value(string $key, string $language): object
    {
        $id = DB::table('translation_keys')->where('kind', 1)->whereNull('namespace')->whereNull('group_name')->whereNotIn('id', $this->madeKeys)->whereRaw('BINARY key_text = ?', [$key])->orderBy('id')->value('id');
        $this->assertNotNull($id, "the base has no key {$key}");
        $row = DB::table('translation_values')->where('key_id', $id)->where('language_code', $language)->first();
        $this->assertNotNull($row, "{$key} has no {$language} row");

        return $row;
    }

    private function setText(string $key, string $language, string $text, int $origin): void
    {
        $row = $this->value($key, $language);
        $this->saved[$key . '|' . $language] ??= ['id' => (int) $row->id, 'text' => $row->text, 'origin' => (int) $row->origin];
        DB::table('translation_values')->where('id', $row->id)->update(['text' => $text, 'origin' => $origin]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // a database nobody ran the importer on (the template of a test server) holds no base text at all: the files are imported first, inside a transaction the test takes back
        DB::beginTransaction();
        $has = DB::table('translation_keys')->where('kind', 1)->whereNull('namespace')->whereNull('group_name')->whereRaw('BINARY key_text = ?', ['success'])->exists();
        if (! $has) {
            Artisan::call('i18n:import-files');
        }
    }

    protected function tearDown(): void
    {
        if ($this->madeKeys !== []) {
            DB::table('translation_keys')->whereIn('id', $this->madeKeys)->delete();
        }
        foreach ($this->saved as $one) {
            DB::table('translation_values')->where('id', $one['id'])->update(['text' => $one['text'], 'origin' => $one['origin']]);
        }
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function run_(): void
    {
        (require base_path(self::MIGRATION))->up();
    }

    public function test_a_row_that_still_holds_the_old_default_takes_the_new_text(): void
    {
        $this->setText('success', 'ar', 'نجاح', 1);
        $this->setText('uid', 'en', 'Unique ID', 1);
        $version = (int) DB::table('translation_versions')->where('language_code', 'ar')->where('scope', 1)->value('version');

        $this->run_();

        $this->assertSame('تم بنجاح', $this->value('success', 'ar')->text);
        $this->assertSame('UID', $this->value('uid', 'en')->text);
        $this->assertGreaterThan($version, (int) DB::table('translation_versions')->where('language_code', 'ar')->where('scope', 1)->value('version'), 'the bundle is not rebuilt');
    }

    public function test_a_text_the_administrator_typed_is_not_touched(): void
    {
        $this->setText('success', 'ar', 'نجاح', 2);            // the very default text, but typed in the panel
        $this->setText('uid', 'en', 'Member number', 1);        // another text
        $version = (int) DB::table('translation_versions')->where('language_code', 'en')->where('scope', 1)->value('version');

        $this->run_();

        $this->assertSame('نجاح', $this->value('success', 'ar')->text);
        $this->assertSame('Member number', $this->value('uid', 'en')->text);
        $this->assertSame($version, (int) DB::table('translation_versions')->where('language_code', 'en')->where('scope', 1)->value('version'), 'nothing changed, nothing is rebuilt');
    }

    public function test_the_other_keys_with_the_same_words_are_not_touched(): void
    {
        $other = DB::table('translation_keys')->where('kind', 1)->where('namespace', 'invitation')->whereRaw('BINARY key_text = ?', ['success'])->value('id');
        $before = $other ? DB::table('translation_values')->where('key_id', $other)->pluck('text', 'language_code')->all() : [];
        $this->setText('success', 'ar', 'نجاح', 1);

        $this->run_();

        if ($other) {
            $this->assertSame($before, DB::table('translation_values')->where('key_id', $other)->pluck('text', 'language_code')->all());
        }
        $this->assertSame('Success', $this->value('success', 'en')->text, 'the English of success is not part of this');
    }

    /** a key of another place or kind, or spelt with other letters, holding the very default text */
    private function fixture(string $key, string $language, string $text, array $place = []): int
    {
        $id = DB::table('translation_keys')->insertGetId($place + [
            'kind' => 1, 'namespace' => null, 'group_name' => null, 'key_text' => $key,
            'key_hash' => sha1('fixture|' . uniqid('', true)), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->madeKeys[] = $id;
        DB::table('translation_values')->insert([
            'key_id' => $id, 'language_code' => $language, 'text' => $text, 'origin' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function textOf(int $keyId, string $language): string
    {
        return (string) DB::table('translation_values')->where('key_id', $keyId)->where('language_code', $language)->value('text');
    }

    public function test_only_the_exact_default_of_exactly_that_key_in_the_base_place_moves(): void
    {
        $this->setText('success', 'ar', 'نجاح', 1);
        $this->setText('uid', 'en', 'Unique ID', 1);

        // the collation calls these the same text as the default (a diacritic, another case); the bytes differ
        $diacritic = $this->fixture('success', 'ar', 'نَجاح');
        $lower = $this->fixture('uid', 'en', 'unique id');
        // the default text under the right key, in another place
        $inNamespace = $this->fixture('success', 'ar', 'نجاح', ['namespace' => 'fixture-ns']);
        $inGroup = $this->fixture('success', 'ar', 'نجاح', ['group_name' => 'fixture-group']);
        $otherKind = $this->fixture('success', 'ar', 'نجاح', ['kind' => 2]);
        // the default text under a key spelt with other letters (the collation calls them the same key)
        $capitalSuccess = $this->fixture('Success', 'ar', 'نجاح');
        $capitalUid = $this->fixture('UID', 'en', 'Unique ID');

        $this->run_();

        $this->assertSame('نَجاح', $this->textOf($diacritic, 'ar'), 'a text only the collation calls the default moved');
        $this->assertSame('unique id', $this->textOf($lower, 'en'), 'a text only the collation calls the default moved');
        $this->assertSame('نجاح', $this->textOf($inNamespace, 'ar'), 'a key of a namespace moved');
        $this->assertSame('نجاح', $this->textOf($inGroup, 'ar'), 'a key of a group moved');
        $this->assertSame('نجاح', $this->textOf($otherKind, 'ar'), 'a key of another kind moved');
        $this->assertSame('نجاح', $this->textOf($capitalSuccess, 'ar'), 'a key spelt Success moved');
        $this->assertSame('Unique ID', $this->textOf($capitalUid, 'en'), 'a key spelt UID moved');
        // and the two real ones did
        $this->assertSame('تم بنجاح', $this->value('success', 'ar')->text);
        $this->assertSame('UID', $this->value('uid', 'en')->text);
    }
}
