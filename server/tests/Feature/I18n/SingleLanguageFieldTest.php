<?php

declare(strict_types=1);

namespace Tests\Feature\I18n;

use App\Models\Language;
use App\Support\I18n\ContentKeys;
use App\Support\I18n\SingleLanguageField;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Owner rule (2026-11-13): a text the app shows in several languages is ONE box in the admin form, saved as the default language's text;
 * the other languages come from the translation page. SingleLanguageField is that box.
 */
final class SingleLanguageFieldTest extends TestCase
{
    use DatabaseTransactions;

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

    public function test_the_box_is_required_whatever_the_default_language_is_and_keeps_its_other_rules(): void
    {
        foreach (['en', 'ar'] as $code) {
            $this->defaultIs($code);
            $rules = ['f' => SingleLanguageField::rules(['string', 'max:5'])];

            $this->assertFalse(Validator::make(['f' => ''], $rules)->passes(), "empty box, default $code");
            $this->assertFalse(Validator::make([], $rules)->passes());
            $this->assertTrue(Validator::make(['f' => 'ok'], $rules)->passes());
            $this->assertFalse(Validator::make(['f' => 'too long'], $rules)->passes());
        }
    }

    public function test_the_link_opens_the_content_tab_on_this_rows_key(): void
    {
        $url = SingleLanguageField::translationsUrl('rooms', 7, 'name');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        $this->assertSame('content', $q['scope']);
        $this->assertSame(ContentKeys::keyText('rooms', 7, 'name'), $q['q']);
        $this->assertStringContainsString('/translations?', $url);
    }

    public function test_a_new_row_has_a_hint_but_no_link_and_an_existing_row_has_the_link(): void
    {
        $new = SingleLanguageField::help('rooms', null, 'name');
        $edit = SingleLanguageField::help('rooms', 7, 'name');

        $this->assertStringNotContainsString('<a ', $new);
        $this->assertStringContainsString('<a href="', $edit);
        $this->assertStringContainsString(e(SingleLanguageField::translationsUrl('rooms', 7, 'name')), $edit);
    }

    public function test_the_link_text_cannot_inject_markup_through_the_table_or_field(): void
    {
        $html = SingleLanguageField::help('rooms"><script>alert(1)</script>', 7, 'na"me');

        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_text_builds_a_real_required_box_with_the_link(): void
    {
        $this->defaultIs('en');
        $form = new \Encore\Admin\Form(new \App\Models\User());

        $field = SingleLanguageField::text($form, 'rooms', 'name', 'Name', 7, ['string', 'max:5']);

        $this->assertInstanceOf(\Encore\Admin\Form\Field\Text::class, $field);
        $this->assertSame('name', $field->column());
        $this->assertSame('Name', $field->label());

        $this->assertTrue($field->getValidator(['name' => ''])->fails(), 'empty box refused');
        $this->assertTrue($field->getValidator(['name' => 'too long'])->fails());
        $this->assertFalse($field->getValidator(['name' => 'ok'])->fails());

        $help = (new \ReflectionProperty($field, 'help'))->getValue($field);
        $this->assertSame(SingleLanguageField::help('rooms', 7, 'name'), $help['text']);
        $this->assertStringContainsString('<a href="', $help['text']);
    }
}
