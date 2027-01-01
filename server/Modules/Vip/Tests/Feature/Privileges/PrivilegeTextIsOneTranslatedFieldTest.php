<?php

namespace Modules\Vip\Tests\Feature\Privileges;

use App\Models\Language;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Vip\Entities\VipPrivilege;
use Modules\Vip\Http\Resources\VipPrivilegeResource;
use Tests\TestCase;

/**
 * owner 11-13: a privilege's name and title are ONE field each, in the panel's default language; the other languages are translations.
 * vip_privileges used to carry name + en_name and title + en_title. The migration folds the old pairs into translations (no text lost),
 * and the API answers the one field in the user's language with the fallback to the default.
 *
 * Without DatabaseTransactions on purpose: the migration test adds and drops columns (DDL commits), so it cleans up after itself.
 */
class PrivilegeTextIsOneTranslatedFieldTest extends TestCase
{
    private const MIGRATION = '/Database/Migrations/2026_11_13_100000_fold_vip_privileges_language_columns_into_translations.php';

    private array $rows = [];

    private ?string $defaultBefore = null;

    private bool $madeFrench = false;

    private bool $backupExisted = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupExisted = Schema::hasTable('f_vip__privileges_language_backup');
        $this->defaultBefore = Language::defaultCode();
        foreach (['ar', 'en'] as $code) {
            if (! DB::table('languages')->where('code', $code)->exists()) {
                DB::table('languages')->insert(['code' => $code, 'name' => $code, 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    protected function tearDown(): void
    {
        if ($this->rows !== []) {
            $keys = DB::table('translation_keys')->where('ref_table', 'vip_privileges')->whereIn('ref_id', $this->rows)->pluck('id');
            DB::table('translation_values')->whereIn('key_id', $keys)->delete();
            DB::table('translation_keys')->whereIn('id', $keys)->delete();
            DB::table('vip_privileges')->whereIn('id', $this->rows)->delete();
        }
        $this->setDefault($this->defaultBefore ?? 'en');
        if ($this->madeFrench) {
            DB::table('languages')->where('code', 'fr')->delete();
        }
        // a database the fold already ran on (a fresh install) has the backup table before the class starts: it stays, only this test's rows go
        if ($this->backupExisted) {
            DB::table('f_vip__privileges_language_backup')->whereIn('privilege_id', $this->rows)->delete();
        } else {
            Schema::dropIfExists('f_vip__privileges_language_backup');
        }
        foreach (['en_name' => 'text', 'en_title' => 'string'] as $column => $type) {
            if (Schema::hasColumn('vip_privileges', $column)) {
                Schema::table('vip_privileges', fn ($t) => $t->dropColumn($column));
            }
        }
        parent::tearDown();
    }

    private function setDefault(string $code): void
    {
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $code)->update(['is_enabled' => 1, 'is_default' => 1]);
        Language::flushRegistry();
    }

    private function translation(int $id, string $field, string $language): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.key_hash', \App\Support\I18n\ContentKeys::hash('vip_privileges', $id, $field))->where('v.language_code', $language)->value('v.text');
    }

    /** the OLD shape: the pair of columns the migration folds */
    private function oldRow(int $type, string $name, string $enName, string $title, string $enTitle): int
    {
        foreach (['en_name' => fn ($t) => $t->text('en_name')->nullable(), 'en_title' => fn ($t) => $t->string('en_title')->nullable()] as $column => $add) {
            if (! Schema::hasColumn('vip_privileges', $column)) {
                Schema::table('vip_privileges', $add);
            }
        }

        return $this->rows[] = DB::table('vip_privileges')->insertGetId([
            'type' => $type, 'name' => $name, 'en_name' => $enName, 'title' => $title, 'en_title' => $enTitle, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function runMigration(): void
    {
        (require dirname(__DIR__, 3) . self::MIGRATION)->up();
    }

    public function test_with_arabic_as_the_default_the_english_column_becomes_the_english_translation_and_nothing_is_lost(): void
    {
        $this->setDefault('ar');
        $id = $this->oldRow(231, 'إطار', 'Frame', 'إطار الصورة', 'Avatar frame');

        $this->runMigration();

        $row = DB::table('vip_privileges')->find($id);
        $this->assertSame(['إطار', 'إطار الصورة'], [$row->name, $row->title]);
        $this->assertSame('Frame', $this->translation($id, 'name', 'en'));
        $this->assertSame('Avatar frame', $this->translation($id, 'title', 'en'));
        $this->assertFalse(Schema::hasColumn('vip_privileges', 'en_name'));
        $this->assertFalse(Schema::hasColumn('vip_privileges', 'en_title'));
    }

    public function test_with_english_as_the_default_the_english_column_becomes_the_column_and_the_old_text_the_arabic_translation(): void
    {
        $this->setDefault('en');
        $id = $this->oldRow(232, 'إطار', 'Frame', 'إطار الصورة', 'Avatar frame');
        $blank = $this->oldRow(233, 'فقاعة', '', '', '');

        $this->runMigration();

        $row = DB::table('vip_privileges')->find($id);
        $this->assertSame(['Frame', 'Avatar frame'], [$row->name, $row->title]);
        $this->assertSame('إطار', $this->translation($id, 'name', 'ar'));
        $this->assertSame('إطار الصورة', $this->translation($id, 'title', 'ar'));
        // an English text that was never written: the Arabic one stays as the column, nothing is made up
        $this->assertSame('فقاعة', DB::table('vip_privileges')->where('id', $blank)->value('name'));
        $this->assertNull($this->translation($blank, 'name', 'ar'));
    }

    private function frenchDefault(): void
    {
        if (! DB::table('languages')->where('code', 'fr')->exists()) {
            DB::table('languages')->insert(['code' => 'fr', 'name' => 'fr', 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->madeFrench = true;
        }
        $this->setDefault('fr');
    }

    public function test_with_another_default_language_the_english_text_is_the_column_and_the_arabic_one_is_kept_as_arabic(): void
    {
        $this->frenchDefault();
        $id = $this->oldRow(236, 'إطار', 'Frame', 'إطار الصورة', 'Avatar frame');

        $this->runMigration();

        $row = DB::table('vip_privileges')->find($id);
        $this->assertSame(['Frame', 'Avatar frame'], [$row->name, $row->title], 'not the Arabic text as the column of a French panel');
        $this->assertSame('إطار', $this->translation($id, 'name', 'ar'));
        $this->assertSame('إطار الصورة', $this->translation($id, 'title', 'ar'));
    }

    public function test_the_old_column_wins_over_a_different_translation_and_the_replaced_one_is_in_the_backup(): void
    {
        $this->setDefault('ar');
        $id = $this->oldRow(237, 'إطار', 'NewEn', 't', 'Title');
        $key = \App\Support\I18n\ContentKeys::ensure('vip_privileges', $id, 'name', 'إطار');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'en', 'text' => 'OldTranslation', 'origin' => 2, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->runMigration();

        $this->assertSame('NewEn', $this->translation($id, 'name', 'en'), 'the old column text is not lost');
        $backup = DB::table('f_vip__privileges_language_backup')->where('privilege_id', $id)->first();
        $this->assertSame(['إطار', 'NewEn', 't', 'Title'], [$backup->name, $backup->en_name, $backup->title, $backup->en_title], 'the old columns are in the backup');
        $this->assertSame([['field' => 'name', 'language' => 'en', 'text' => 'OldTranslation']], json_decode($backup->replaced, true), 'the replaced translation is in the backup');
    }

    public function test_down_puts_the_old_columns_and_the_replaced_translation_back(): void
    {
        $this->setDefault('en');
        $id = $this->oldRow(238, 'إطار', 'Frame', 'عنوان', 'Title');
        $key = \App\Support\I18n\ContentKeys::ensure('vip_privileges', $id, 'name', 'Frame');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'ar', 'text' => 'ترجمة قديمة', 'origin' => 2, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $migration = require dirname(__DIR__, 3) . self::MIGRATION;
        $migration->up();
        $this->assertSame('إطار', $this->translation($id, 'name', 'ar'));

        $migration->down();

        $row = DB::table('vip_privileges')->find($id);
        $this->assertSame(['إطار', 'Frame', 'عنوان', 'Title'], [$row->name, $row->en_name, $row->title, $row->en_title]);
        $this->assertSame('ترجمة قديمة', $this->translation($id, 'name', 'ar'));
    }

    public function test_an_old_registration_with_name_and_name_en_keeps_both_texts_until_the_features_register_keys(): void
    {
        $this->setDefault('en');
        \App\Admin\Support\PanelSlots::forget('vip.privileges', '239');
        \Modules\Vip\Support\Privileges\PrivilegeKinds::register(239, 'qa', ['mode' => 'switch', 'name' => 'عربي', 'name_en' => 'English']);
        try {
            \Modules\Vip\Support\Privileges\PrivilegeKinds::sync();
            $row = DB::table('vip_privileges')->where('type', 239)->first();
            $this->rows[] = $row->id;
            $this->assertSame('English', $row->name);
            $this->assertSame('عربي', $this->translation($row->id, 'name', 'ar'));
        } finally {
            \App\Admin\Support\PanelSlots::forget('vip.privileges', '239');
        }
    }

    public function test_the_api_answers_the_one_field_in_the_users_language_with_the_default_as_the_fallback(): void
    {
        $this->setDefault('en');
        $id = DB::table('vip_privileges')->insertGetId(['type' => 235, 'name' => 'Frame', 'title' => 'Avatar frame', 'created_at' => now(), 'updated_at' => now()]);
        $this->rows[] = $id;
        $key = \App\Support\I18n\ContentKeys::ensure('vip_privileges', $id, 'name', 'Frame');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'ar', 'text' => 'إطار', 'origin' => 2, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $privilege = VipPrivilege::query()->findOrFail($id);

        app()->setLocale('ar');
        $answer = (new VipPrivilegeResource($privilege))->toArray(request());
        $this->assertSame('إطار', $answer['name'], 'the translated name');
        $this->assertSame('Avatar frame', $answer['title'], 'a title nobody translated falls back to the default language');

        app()->setLocale('en');
        $this->assertSame('Frame', (new VipPrivilegeResource($privilege))->toArray(request())['name']);

        foreach (array_keys($answer) as $key) {
            $this->assertDoesNotMatchRegularExpression('/(^|_)(en|ar)(_|$)/', (string) $key, "the answer has no key of a language: {$key}");
        }
    }
}
