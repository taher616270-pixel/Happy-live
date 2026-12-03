<?php

namespace Tests\Feature\Admin;

use Encore\Admin\Form\Field\Image;
use Tests\TestCase;

/** The picture field of an action's modal form (Interactor image()) is the kit file-field, and a chosen picture gets a thumb and a remove button (spec 11-11). */
class PanelFileFieldKitTest extends TestCase
{
    private function modalField(): string
    {
        $field = new Image('invoice', 'Invoice');
        $field->setView('admin::actions.form.file');

        return (string) $field->render();
    }

    public function test_an_action_image_field_is_the_kit_drop_zone_not_the_browser_file_input(): void
    {
        $html = $this->modalField();

        $this->assertStringContainsString('data-file-field', $html);
        $this->assertStringContainsString('pnl-upload pnl-upload--compact', $html);
        $this->assertStringContainsString('data-file-clear', $html);
        $this->assertStringContainsString('<span class="pnl-up-chosen" hidden>', $html);
        $this->assertMatchesRegularExpression('#<input type="file" class="pnl-sr"[^>]*name="invoice"[^>]*accept="image/\*"#', $html);
        $this->assertStringNotContainsString('form-group', $html);
        $this->assertStringNotContainsString('fileinput', $html);
    }

    public function test_the_script_and_the_style_know_the_chosen_picture_thumb_and_remove(): void
    {
        $js = file_get_contents(public_path('js/panel-kit.js'));
        $css = file_get_contents(public_path('css/panel-kit.css'));

        $this->assertStringContainsString('URL.createObjectURL(file)', $js);
        $this->assertStringContainsString('data-file-clear', $js);
        $this->assertStringContainsString('.pnl-upload--compact{flex-direction:row', $css);
        $this->assertStringContainsString('function compactFile', $js);
        $this->assertStringContainsString('color-mix(in srgb,var(--text-secondary) 70%,var(--surface-raised))', $css);
        $this->assertStringContainsString('.pnl-file{min-height:44px', $css);
    }

    public function test_latin_runs_in_a_hint_are_isolated_left_to_right_and_the_text_is_escaped(): void
    {
        $html = \Illuminate\Support\Facades\Blade::render('<x-panel.file-field name="f" :compact="true" hint="PNG أو JPG حتى 4 MB & <b>" />');

        $this->assertStringContainsString('<bdi dir="ltr">PNG</bdi> أو <bdi dir="ltr">JPG</bdi> حتى <bdi dir="ltr">4 MB</bdi>', $html);
        $this->assertStringContainsString(" &amp; &lt;", $html, "an escaped ampersand is not cut into a run");
        $this->assertStringNotContainsString('<b>"', $html);
        $this->assertStringContainsString('&lt;<bdi dir="ltr">b</bdi>&gt;', $html);
    }
}
