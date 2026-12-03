<?php

namespace Modules\Mall\Tests\Feature\Admin;

use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/** #748: the shared collapsed "Developer settings" block. */
class DeveloperSettingsSectionTest extends TestCase
{
    private function renderKv($value): string
    {
        return view('admin::form.keyvalue', [
            'viewClass' => ['form-group' => 'form-group', 'label' => 'col-sm-2', 'field' => 'col-sm-8'],
            'label'     => 'L',
            'column'    => 'key_json',
            'name'      => 'key_json',
            'value'     => $value,
            'errors'    => new ViewErrorBag(),
        ])->render();
    }

    public function test_saved_pairs_are_rendered_exactly_as_stored(): void
    {
        $html = $this->renderKv(['color' => 'red', 'size' => 'a "q" <b>']);

        $this->assertStringContainsString('value="color"', $html);
        $this->assertStringContainsString('value="red"', $html);
        $this->assertStringContainsString('value="size"', $html);
        $this->assertStringContainsString('value="a &quot;q&quot; &lt;b&gt;"', $html);
        $this->assertSame(2, substr_count($html, 'name="key_json[keys][]"') - 1, 'two rows + the template');
    }

    public function test_an_empty_form_starts_with_no_placeholder_row(): void
    {
        // Encore's default value for a new form is ['' => ''].
        foreach ([['' => ''], [], null] as $empty) {
            $html = $this->renderKv($empty);
            // only the <template> copy carries an input
            $this->assertSame(1, substr_count($html, 'name="key_json[keys][]"'));
            $this->assertSame(1, substr_count($html, 'key_json-add'));
        }
    }

    public function test_the_block_is_collapsed_titled_and_noted_with_translations(): void
    {
        $html = view('mall::partials.developer-settings-open')->render();

        $this->assertStringContainsString('<details class="dev-settings">', $html);
        $this->assertStringNotContainsString('<details open', $html);
        app()->setLocale('ar');
        $html = view('mall::partials.developer-settings-open')->render();
        $this->assertStringContainsString(__('Developer settings'), $html);
        $this->assertStringContainsString(__('Developer settings note'), $html);
        $this->assertNotSame('Developer settings', __('Developer settings'), 'ar key must be translated');
    }

    public function test_only_fully_blank_rows_are_hidden_not_half_filled_ones(): void
    {
        $html = $this->renderKv(['' => 'orphan', 'lonely' => '', 'zero' => '0']);

        $this->assertStringContainsString('value="orphan"', $html);
        $this->assertStringContainsString('value="lonely"', $html);
        $this->assertStringContainsString('value="0"', $html);
        $this->assertSame(3, substr_count($html, 'name="key_json[keys][]"') - 1);
    }

    public function test_the_add_button_says_add_with_a_plus_icon(): void
    {
        app()->setLocale('ar');
        $html = $this->renderKv([]);

        $this->assertStringContainsString('fa-plus', $html);
        $this->assertStringContainsString(__('Add'), $html);
        $this->assertNotSame('Add', __('Add'), 'ar key must be translated');
        $this->assertStringNotContainsString('admin.new', $html);
    }

    public function test_add_wraps_the_fields_in_one_balanced_details_block(): void
    {
        view()->share('errors', new ViewErrorBag());
        $form = new \Encore\Admin\Form(new \Modules\Mall\Models\Ware());
        \Modules\Mall\Admin\Support\DeveloperSettings::add($form, true, true);

        $html = '';
        foreach ($form->builder()->fields() as $f) {
            $html .= $f->render();
        }

        $this->assertSame(1, substr_count($html, '<details'));
        $this->assertSame(1, substr_count($html, '</details>'));
        $this->assertStringContainsString('name="key"', $html);
        $this->assertStringContainsString('key_json[keys][]', $html);
        $this->assertLessThan(strpos($html, 'name="key"'), strpos($html, 'dev-settings__body'));
        $this->assertGreaterThan(strpos($html, 'key_json[keys][]'), strpos($html, '</details>'));

        $none = new \Encore\Admin\Form(new \Modules\Mall\Models\Ware());
        $before = count($none->builder()->fields());
        \Modules\Mall\Admin\Support\DeveloperSettings::add($none, false, false);
        $this->assertCount($before, $none->builder()->fields());
    }
}
