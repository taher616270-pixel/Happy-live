<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Two things the owner saw in the panel's tables and forms: an empty drop-down button next to the search of a table with batch actions (the kit hides the group with
 * .pnl-batch-btn, and a stronger toolbar rule showed it again), and small Hindi digits ("٣٠") in the slider and the stepper (a browser draws type=number in the language of its own interface).
 */
class PanelKitNumbersAndBatchTest extends TestCase
{
    private function batch(array $actions): string
    {
        return view('admin::grid.batch-actions', ['holdAll' => false, 'actions' => collect($actions), 'all' => 'grid-select-all', 'row' => 'grid-row'])->render();
    }

    public function test_a_table_with_no_batch_action_draws_no_batch_group(): void
    {
        $this->assertStringNotContainsString('pnl-batch-btn', $this->batch([]));
        $this->assertStringContainsString('pnl-batch-btn', $this->batch([new class {
            public function getElementClass(bool $dot = true): string { return 'x'; }

            public function render(): string { return 'Delete'; }
        }]));
    }

    public function test_the_toolbar_rule_does_not_show_the_batch_group_again(): void
    {
        $css = view('css.theme-tokens')->getPath();
        $css = (string) file_get_contents($css);

        $this->assertStringContainsString('.grid-toolbar .btn-group:not(.pnl-batch-btn)', $css);
        $this->assertDoesNotMatchRegularExpression('/\.grid-toolbar \.btn-group\s*\{[^}]*display:\s*inline-flex/', $css, 'a plain .btn-group rule with display beats .pnl-batch-btn{display:none}');
        $this->assertStringContainsString('.grid-toolbar .pnl-batch-btn { display: none;', $css);
    }

    public function test_the_kits_number_fields_are_text_with_a_digits_keyboard(): void
    {
        $range = Blade::render('<x-panel.range-field label="Rate" name="rate" id="rate" :min="0" :max="100" :step="1" :value="30" />');
        $this->assertStringNotContainsString('type="number"', $range);
        $this->assertMatchesRegularExpression('/<input type="text" inputmode="numeric"[^>]*data-numeric[^>]*id="rate"/', $range);

        $stepper = (string) view('admin::form.number', ['column' => 'n', 'id' => 'n', 'name' => 'n', 'label' => 'N', 'value' => 3, 'attributes' => 'type="text" id="n" name="n" value="3" class="form-control"', 'viewClass' => ['label' => '', 'field' => '', 'form-group' => ''], 'errorKey' => 'n', 'help' => null, 'errors' => new \Illuminate\Support\ViewErrorBag(), 'prepend' => '', 'append' => ''])->render();
        $this->assertStringNotContainsString('type="number"', $stepper);
        $this->assertStringContainsString('data-numeric', $stepper);
    }

    /** @return array<string, mixed> */
    private function numbers(): array
    {
        $node = trim((string) @shell_exec('node --version 2>&1'));
        if (! str_starts_with($node, 'v')) {
            $this->markTestSkipped('node is not available');
        }
        $out = json_decode((string) shell_exec('node ' . escapeshellarg(base_path('tests/js/numbers_are_latin.mjs')) . ' 2>&1'), true);
        $this->assertIsArray($out);

        return $out;
    }

    public function test_the_script_changes_only_the_digits_and_upgrades_number_inputs(): void
    {
        $n = $this->numbers();

        $this->assertSame(['value' => '30', 'invalid' => false, 'message' => ''], $n['arabic'], 'Arabic-Indic digits typed become 0-9');
        $this->assertSame('1.5', $n['persian']['value'], 'Persian digits and the Arabic decimal mark become 0-9 and a point');
        $this->assertSame(['type' => 'text', 'mode' => 'numeric', 'marked' => true], $n['upgraded'], 'a type=number a feature printed becomes a text input');
    }

    public function test_a_wrong_value_is_marked_not_changed_and_stops_the_form(): void
    {
        $n = $this->numbers();

        // money fields: the number the person typed is the number that would be sent, so it is never "fixed" for him
        $this->assertSame('-5', $n['negative']['value'], 'the minus is kept (it used to become 5)');
        $this->assertTrue($n['negative']['invalid']);
        $this->assertSame('250', $n['overMax']['value'], 'a number over max is kept (it used to be cut to max)');
        $this->assertTrue($n['overMax']['invalid']);
        $this->assertSame('1e5', $n['exponent']['value'], 'letters are kept (1e5 used to become 15)');
        $this->assertTrue($n['exponent']['invalid']);
        foreach (['negativeMin1', 'underMin', 'trailingMinus', 'letters'] as $case) {
            $this->assertTrue($n[$case]['invalid'], $case);
            $this->assertNotSame('', $n[$case]['message'], $case);
        }
        $this->assertTrue($n['submitBlocked'], 'the form does not submit while a field is wrong');
        $this->assertTrue($n['submitAllowed'], 'and does once every field is right');
    }

    public function test_a_right_value_is_not_marked_and_a_fixed_one_clears(): void
    {
        $n = $this->numbers();

        foreach (['okSigned', 'okEmpty', 'okInRange', 'cleared'] as $case) {
            $this->assertFalse($n[$case]['invalid'], $case);
        }
        $this->assertSame('-2.5', $n['okSigned']['value'], 'a minus is fine where min allows it');
    }
}
