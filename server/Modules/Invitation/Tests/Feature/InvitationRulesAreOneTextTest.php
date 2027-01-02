<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\Language;
use App\Support\I18n\ContentKeys;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Modules\Invitation\Admin\Controllers\InvitationSettingsController;
use Modules\Invitation\Entities\InvitationRules;
use Modules\Invitation\Http\Controllers\InvitationController;
use Tests\TestCase;

/**
 * Owner 2026-11-13: no field written once per language. The invitation rules text is ONE box in the panel's default language (the only
 * thing the form insists on); the other languages are translations of it; the app's explain-invitation reads the reader's language and
 * falls back to the default one; the two old settings rows (ar / en) are folded in by the migration and kept.
 */
final class InvitationRulesAreOneTextTest extends TestCase
{
    use DatabaseTransactions;

    private function defaultIs(string $code): void
    {
        DB::table('languages')->delete();
        foreach (['en', 'ar', 'tr'] as $c) {
            DB::table('languages')->insert([
                'code' => $c, 'name' => $c, 'native_name' => $c, 'direction' => 'LTR',
                'is_enabled' => 1, 'is_default' => $c === $code ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Language::flushRegistry();
    }

    private function migration(): object
    {
        return require base_path('Modules/Invitation/Database/Migrations/2026_11_13_100000_create_the_invitation_rules_table.php');
    }

    private function oldRows(?string $ar, ?string $en): void
    {
        DB::table('settings')->whereIn('key', ['invitation_content_ar', 'invitation_content_en'])->delete();
        foreach (['ar' => $ar, 'en' => $en] as $code => $text) {
            if ($text !== null) {
                DB::table('settings')->insert(['key' => 'invitation_content_' . $code, 'value' => $text, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('f_invite_code__rules')->delete();
    }

    private function translation(int $id, string $code): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.key_text', ContentKeys::keyText('f_invite_code__rules', $id, 'content'))->where('v.language_code', $code)->value('v.text');
    }

    /** @return array<string, \Encore\Admin\Form\Field> */
    private function fields(): array
    {
        $form = (new \ReflectionMethod(InvitationSettingsController::class, 'form'))->invoke(app(InvitationSettingsController::class));
        $out = [];
        foreach ($form->builder()->fields() as $field) {
            $out[$field->column()] = $field;
        }

        return $out;
    }

    private function explain(string $locale): string
    {
        App::setLocale($locale);
        $reply = app(InvitationController::class)->explain();

        return (string) $reply->getData(true)['data'];
    }

    public function test_the_form_has_one_rules_box_and_no_second_language_box(): void
    {
        $this->defaultIs('ar');
        $fields = $this->fields();

        $this->assertArrayHasKey('content', $fields);
        $this->assertArrayNotHasKey('content_en', $fields);
        $this->assertStringNotContainsString('English', (string) $fields['content']->label());
        $this->assertStringNotContainsString('بالإنجليزية', (string) $fields['content']->label());
    }

    public function test_the_rules_box_is_required_in_the_default_language_only(): void
    {
        foreach (['ar', 'en'] as $default) {
            $this->defaultIs($default);
            $rules = (new \ReflectionProperty($this->fields()['content'], 'rules'))->getValue($this->fields()['content']);
            $this->assertContains('required', (array) $rules);
        }
    }

    public function test_the_migration_folds_the_two_old_rows_into_one_text_and_one_translation(): void
    {
        $this->defaultIs('ar');
        $this->oldRows('شروط عربي', 'English rules');
        $this->migration()->up();

        $row = InvitationRules::query()->first();
        $this->assertSame('شروط عربي', $row->content);
        $this->assertSame('English rules', $this->translation($row->id, 'en'));
        $this->assertSame('شروط عربي', DB::table('settings')->where('key', 'invitation_content_ar')->value('value'), 'the old rows are kept');

        $this->migration()->up();
        $this->assertSame(1, InvitationRules::query()->count(), 'a second run changes nothing');
    }

    public function test_the_migration_on_an_english_default_keeps_the_english_as_the_text(): void
    {
        $this->defaultIs('en');
        $this->oldRows('شروط عربي', 'English rules');
        $this->migration()->up();

        $row = InvitationRules::query()->first();
        $this->assertSame('English rules', $row->content);
        $this->assertSame('شروط عربي', $this->translation($row->id, 'ar'));
    }

    public function test_a_server_that_only_ever_wrote_one_language_loses_nothing(): void
    {
        $this->defaultIs('en');
        $this->oldRows('شروط عربي فقط', null);
        $this->migration()->up();

        $this->assertSame('شروط عربي فقط', InvitationRules::query()->first()->content);
    }

    public function test_a_failure_while_writing_the_translation_leaves_nothing_and_the_rerun_is_complete(): void
    {
        $this->defaultIs('ar');
        $this->oldRows('شروط عربي', 'English rules');

        $armed = true;
        DB::listen(function ($query) use (&$armed) {
            if ($armed && stripos($query->sql, 'translation_values') !== false && stripos($query->sql, 'insert') !== false) {
                throw new \RuntimeException('probe: the translation insert fails');
            }
        });

        try {
            $this->migration()->up();
            $this->fail('the probe exception must come out of the migration');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('probe', $e->getMessage());
        }
        $this->assertSame(0, InvitationRules::query()->count(), 'the row is rolled back with the failed translation');

        $armed = false;
        $this->migration()->up();
        $row = InvitationRules::query()->first();
        $this->assertSame('شروط عربي', $row->content);
        $this->assertSame('English rules', $this->translation($row->id, 'en'));
        $this->assertSame(1, InvitationRules::query()->count());
    }

    public function test_a_rerun_completes_a_row_that_an_older_half_done_run_left_without_its_translation(): void
    {
        $this->defaultIs('ar');
        $this->oldRows('شروط عربي', 'English rules');
        $id = DB::table('f_invite_code__rules')->insertGetId(['content' => 'شروط عربي', 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertSame(1, InvitationRules::query()->count());
        $this->assertSame('English rules', $this->translation($id, 'en'), 'the lone row got its key and its translation');
    }

    public function test_a_row_edited_since_is_not_touched_by_a_rerun(): void
    {
        $this->defaultIs('ar');
        $this->oldRows('شروط عربي', 'English rules');
        $id = DB::table('f_invite_code__rules')->insertGetId(['content' => 'edited by the admin', 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertSame('edited by the admin', InvitationRules::query()->find($id)->content);
        $this->assertNull($this->translation($id, 'en'));
    }

    public function test_no_translation_is_written_for_a_language_the_server_does_not_have(): void
    {
        $this->defaultIs('ar');
        DB::table('languages')->where('code', 'en')->delete();
        Language::flushRegistry();
        $this->oldRows('شروط عربي', 'English rules');

        $this->migration()->up();

        $row = InvitationRules::query()->first();
        $this->assertSame('شروط عربي', $row->content);
        $this->assertNull($this->translation($row->id, 'en'), 'a value for a language that is not in the languages table must not be written');
    }

    public function test_an_empty_default_language_text_is_never_stored_as_a_translation_of_itself(): void
    {
        $this->defaultIs('ar');
        $this->oldRows('', 'English rules only');

        $this->migration()->up();

        $row = InvitationRules::query()->first();
        $this->assertSame('English rules only', $row->content, 'the other language stands in as the text');
        $this->assertNull($this->translation($row->id, 'en'), 'the stand-in text is the column, not also a translation');
        $this->assertNull($this->translation($row->id, 'ar'));
    }

    public function test_explain_gives_the_reader_their_language_and_falls_back_to_the_default(): void
    {
        $this->defaultIs('ar');
        $this->oldRows('شروط عربي', 'English rules');
        $this->migration()->up();

        $this->assertSame('English rules', $this->explain('en'));
        $this->assertSame('شروط عربي', $this->explain('ar'));
        $this->assertSame('شروط عربي', $this->explain('tr'), 'no Turkish text: the default language answers, not an empty reply');

        $key = DB::table('translation_keys')->where('key_text', ContentKeys::keyText('f_invite_code__rules', InvitationRules::query()->value('id'), 'content'))->first();
        DB::table('translation_values')->insert(['key_id' => $key->id, 'language_code' => 'tr', 'text' => 'Turkce kurallar', 'origin' => 2, 'reviewed' => 1, 'quarantined' => 0, 'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('Turkce kurallar', $this->explain('tr'), 'a third language is read the same way: its own translation');
    }

    public function test_nothing_in_the_feature_reads_or_writes_a_per_language_pair(): void
    {
        $bad = [];
        $files = array_merge(
            glob(base_path('Modules/Invitation/Admin/Controllers/*.php')),
            glob(base_path('Modules/Invitation/Http/Controllers/*.php')),
            glob(base_path('Modules/Invitation/Resources/lang/*/invitation.php')),
        );
        foreach ($files as $file) {
            $text = (string) file_get_contents($file);
            if (preg_match('/invitation_content_(ar|en)|content_en|rules_text_(ar|en)|->e_name/', $text) === 1) {
                $bad[] = basename(dirname($file)) . '/' . basename($file);
            }
        }
        $this->assertSame([], $bad);
    }
}
