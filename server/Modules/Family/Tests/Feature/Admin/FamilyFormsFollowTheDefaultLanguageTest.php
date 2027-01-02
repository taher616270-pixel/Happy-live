<?php

declare(strict_types=1);

namespace Modules\Family\Tests\Feature\Admin;

use App\Models\Language;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Family\Entities\FamilyLevel;
use Modules\Family\Http\Controllers\web\FamilyController;
use Modules\Family\Http\Controllers\web\FamilyLevelController;
use Tests\TestCase;

/**
 * The level name is ONE box in the panel's default language, the only text the form insists on; the other languages
 * come from the translation page. The family form's number of people is optional. The labels are the feature's own
 * proper Arabic.
 */
final class FamilyFormsFollowTheDefaultLanguageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // the controllers refuse a closed families switch; rolled back with the transaction
        DB::table('app_features')->where('slug', 'families')->update(['status' => 1]);
        // the form asks the request's route whether it is creating or editing: this is the create screen
        $route = (new \Illuminate\Routing\Route('GET', 'admin/families/create', []))->name('admin.families.create');
        $route->bind(request());
        request()->setRouteResolver(fn () => $route);
    }

    private function defaultIs(string $code): void
    {
        DB::table('languages')->delete();
        foreach (['en', 'ar'] as $c) {
            DB::table('languages')->insert([
                'code' => $c, 'name' => $c, 'native_name' => $c, 'direction' => 'LTR',
                'is_enabled' => 1, 'is_default' => $c === $code ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Language::flushRegistry();
    }

    /** @return array<string, \Encore\Admin\Form\Field> column => the field of the real form the controller builds */
    private function fields(string $controller): array
    {
        $form = (new \ReflectionMethod($controller, 'form'))->invoke(app($controller));
        $out = [];
        foreach ($form->builder()->fields() as $field) {
            $out[$field->column()] = $field;
        }

        return $out;
    }

    public function test_the_level_form_has_one_name_box_and_no_english_twin_box(): void
    {
        $fields = $this->fields(FamilyLevelController::class);

        $this->assertArrayHasKey('name', $fields);
        $this->assertArrayNotHasKey('name_en', $fields, 'the English name is a translation, not a second box');
    }

    public function test_the_one_level_name_is_required_whatever_the_default_language_is(): void
    {
        foreach (['ar', 'en'] as $default) {
            $this->defaultIs($default);
            $rules = $this->fields(FamilyLevelController::class)['name']->getRules();

            $this->assertFalse(Validator::make(['name' => null], ['name' => $rules])->passes(), "an empty name is refused (default {$default})");
            $this->assertTrue(Validator::make(['name' => 'Gold'], ['name' => $rules])->passes());
        }
    }

    public function test_a_level_is_saved_with_the_name_alone_and_its_key_is_written_for_the_translation_page(): void
    {
        $this->defaultIs('ar');
        $level = FamilyLevel::create(['name' => 'ذهبي', 'exp' => random_int(100000, 999999), 'members' => 20, 'admins' => 2]);

        $this->assertTrue(DB::table('translation_keys')->where('ref_table', 'family_levels')->where('ref_id', $level->id)->exists());
    }

    public function test_the_level_name_is_read_in_the_readers_language(): void
    {
        $this->defaultIs('ar');
        $level = FamilyLevel::create(['name' => 'ذهبي', 'exp' => 2000000000 - random_int(1, 100000), 'members' => 20, 'admins' => 2]);
        $key = \App\Support\I18n\ContentKeys::ensure('family_levels', $level->id, 'name', 'ذهبي');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'en', 'text' => 'Gold', 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $family = new \Modules\Family\Entities\Family(['total_diamond' => $level->exp]);
        $family->setRelation('currentLevel', $level);

        app()->setLocale('en');
        $this->assertSame('Gold', $family->level['level_name']);
        $this->assertSame('Gold', $family->max_level);
        app()->setLocale('ar');
        $this->assertSame('ذهبي', $family->level['level_name']);
    }

    public function test_the_number_of_people_is_optional_and_a_blank_one_is_saved_as_the_default_size(): void
    {
        $form = (new \ReflectionMethod(FamilyController::class, 'form'))->invoke(app(FamilyController::class));
        $num = $this->fields(FamilyController::class)['num'];

        $this->assertTrue(Validator::make(['num' => ''], ['num' => $num->getRules()])->passes(), 'a blank number of people does not stop the save');
        $this->assertFalse(Validator::make(['num' => 'abc'], ['num' => $num->getRules()])->passes());
        $this->assertFalse(Validator::make(['num' => 10001], ['num' => $num->getRules()])->passes());

        $form->input('num', '');
        $form->input('user_id', 0);
        $call = new \ReflectionMethod($form, 'callSaving');
        $call->setAccessible(true);
        $call->invoke($form);

        $this->assertSame(20, $form->input('num'), 'a blank number of people is the default size, never an empty value');
    }

    public function test_the_labels_are_the_features_own_proper_arabic(): void
    {
        app()->setLocale('ar');
        $level = $this->fields(FamilyLevelController::class);
        $labels = array_map(fn ($f) => $f->label(), $level);

        $this->assertSame('اسم المستوى', $labels['name']);
        $this->assertSame('عدد الأشخاص', $labels['members']);
        $this->assertSame('عدد المسؤولين', $labels['admins']);
        $this->assertSame('عدد الأشخاص', $this->fields(FamilyController::class)['num']->label());
        $this->assertStringNotContainsString('المسؤلين', json_encode($labels, JSON_UNESCAPED_UNICODE));
    }
}
