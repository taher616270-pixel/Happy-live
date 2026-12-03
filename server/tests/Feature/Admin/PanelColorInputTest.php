<?php

namespace Tests\Feature\Admin;

use App\Admin\Fields\Color;
use App\Admin\Rules\PanelHexColor;
use Encore\Admin\Form;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** <x-panel.color-input> and `$form->color()`: HEX first, a paste is stored as #RRGGBB, a value that is not a colour is refused. */
class PanelColorInputTest extends TestCase
{
    public function test_a_pasted_code_is_stored_as_six_upper_case_characters(): void
    {
        $this->assertSame('#1A73E8', PanelHexColor::normalize('1a73e8'));
        $this->assertSame('#1A73E8', PanelHexColor::normalize(' #1a73e8 '));
        $this->assertSame('#AABBCC', PanelHexColor::normalize('#abc'));
        $this->assertSame('#AABBCC', PanelHexColor::normalize('ABC'));
        $this->assertSame('#112233', (new Color('c', ['Colour']))->prepare('123'));
    }

    public function test_a_value_that_is_not_a_colour_is_refused(): void
    {
        foreach (['', '#12', '#12345', '#1234567', 'red', 'rgb(1,2,3)', '#GGGGGG', "#123456\n#fff", '#1a73e8;x', '12 34 56 78'] as $bad) {
            $this->assertNull(PanelHexColor::normalize($bad), json_encode($bad));
        }
        $this->assertTrue(Validator::make(['c' => 'red'], ['c' => [new PanelHexColor()]])->fails());
        $this->assertTrue(Validator::make(['c' => ['#fff']], ['c' => [new PanelHexColor()]])->fails());
        $this->assertFalse(Validator::make(['c' => '#fff'], ['c' => [new PanelHexColor()]])->fails());

        $field = new Color('c', ['Colour']);
        $this->assertTrue($field->getValidator(['c' => 'not-a-colour'])->fails(), 'the form field refuses it too');
        $this->assertFalse($field->getValidator(['c' => '1a73e8'])->fails());
    }

    public function test_the_forms_color_call_draws_the_kit_input(): void
    {
        \Encore\Admin\Facades\Admin::bootstrap();   // the panel bootstrap file (app/Admin/bootstrap.php) registers the field
        $this->assertSame(Color::class, Form::findFieldClass('color'));

        $field = new Color('brand', ['Brand']);
        $field->fill(['brand' => '1a73e8']);
        $html = (string) $field->render();

        $this->assertStringContainsString('data-color-input', $html);
        $this->assertStringContainsString('data-color-pick', $html);
        $this->assertMatchesRegularExpression('/<input type="text"[^>]*name="brand"[^>]*value="#1A73E8"[^>]*data-hex-input/', $html);
        $this->assertStringNotContainsString('type="color"', $html);
        $this->assertStringNotContainsString('colorpicker', $html, 'the browser picker and bootstrap-colorpicker are gone');
    }

    public function test_the_component_shows_the_code_and_a_picker_button(): void
    {
        $html = Blade::render('<x-panel.color-input name="c" value="#abc" />');

        $this->assertStringContainsString('value="#AABBCC"', $html);
        $this->assertStringContainsString('data-t-hex="', $html);
        $this->assertStringContainsString('style="--c:#AABBCC"', $html);
        $this->assertStringNotContainsString('type="color"', $html);
    }
}
