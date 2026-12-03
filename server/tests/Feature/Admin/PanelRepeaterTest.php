<?php

namespace Tests\Feature\Admin;

use App\Support\Panel\RepeaterRows;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** x-panel.repeater: render, escaping at every point, and the save side. The script itself is in tests/Browser/PanelRepeaterBrowserTest. */
class PanelRepeaterTest extends TestCase
{
    private const FIELDS = "[['key' => 'id', 'type' => 'hidden'], ['key' => 'name', 'type' => 'text', 'label' => 'Field name', 'maxlength' => 50], ['key' => 'type', 'type' => 'select', 'label' => 'Kind', 'options' => ['text' => 'Text', 'int' => 'Digits'], 'default' => 'text'], ['key' => 'amount', 'type' => 'number', 'label' => 'Amount', 'min' => 0, 'step' => '0.01']]";

    public function test_it_starts_with_one_row_and_a_template_for_the_next(): void
    {
        $html = Blade::render('<form><x-panel.repeater name="fields" :fields="' . self::FIELDS . '" /></form>');

        // one row on the page + the one inside the template
        $this->assertSame(2, substr_count($html, 'data-repeater-row>'));
        $this->assertSame(1, substr_count($html, 'name="fields[0][name]"'));
        $this->assertStringNotContainsString('name="fields[1][name]"', $html);
        $this->assertStringContainsString('name="fields[__INDEX__][name]"', $html);
        $this->assertStringContainsString('name="fields[0][id]"', $html);
        $this->assertStringContainsString('data-repeater-add', $html);
        $this->assertStringContainsString('data-repeater-remove', $html);
        $this->assertStringContainsString('data-repeater-handle', $html);
        $this->assertStringContainsString('maxlength="50"', $html);
        $this->assertStringContainsString('<option value="int"', $html);
        $this->assertStringContainsString('step="0.01"', $html);
    }

    public function test_saved_rows_come_back_in_their_order_with_their_values(): void
    {
        $rows = [['id' => 7, 'name' => 'Account', 'type' => 'int'], ['id' => 9, 'name' => 'Wallet', 'type' => 'text']];
        $html = Blade::render('<x-panel.repeater name="fields" :fields="' . self::FIELDS . '" :rows="$rows" max="5" />', ['rows' => $rows]);

        $this->assertLessThan(strpos($html, 'value="Wallet"'), strpos($html, 'value="Account"'));
        $this->assertStringContainsString('name="fields[1][name]"', $html);
        $this->assertStringNotContainsString('name="fields[2][name]"', $html);
        $this->assertStringContainsString('value="7"', $html);
        $this->assertMatchesRegularExpression('/<option value="int" selected/', $html);
        $this->assertStringContainsString('data-max="5"', $html);
    }

    /** every place the component writes a text of the caller: written raw, each one would let a tag through */
    public static function escapePoints(): array
    {
        $p = '<b id="xss">&"\'';
        $name = [['key' => 'name', 'type' => 'text', 'label' => 'N']];
        $select = fn (array $options) => [['key' => 'type', 'type' => 'select', 'label' => 'T', 'options' => $options]];

        return [
            'text value' => ['<x-panel.repeater name="f" :fields="$f" :rows="[[\'name\' => $p]]" />', ['p' => $p, 'f' => $name]],
            'hidden value' => ['<x-panel.repeater name="f" :fields="$f" :rows="[[\'id\' => $p, \'name\' => \'a\']]" />', ['p' => $p, 'f' => [['key' => 'id', 'type' => 'hidden'], ...$name]]],
            'number value' => ['<x-panel.repeater name="f" :fields="$f" :rows="[[\'amount\' => $p]]" />', ['p' => $p, 'f' => [['key' => 'amount', 'type' => 'number', 'label' => 'A']]]],
            'option label' => ['<x-panel.repeater name="f" :fields="$f" />', ['f' => $select(['a' => $p])]],
            'option value' => ['<x-panel.repeater name="f" :fields="$f" />', ['f' => $select([$p => 'A'])]],
            'default value' => ['<x-panel.repeater name="f" :fields="$f" />', ['f' => [['key' => 'name', 'type' => 'text', 'label' => 'N', 'default' => $p]]]],
            'placeholder' => ['<x-panel.repeater name="f" :fields="$f" />', ['f' => [['key' => 'name', 'type' => 'text', 'label' => 'N', 'placeholder' => $p]]]],
            'field label' => ['<x-panel.repeater name="f" :fields="$f" />', ['f' => [['key' => 'name', 'type' => 'text', 'label' => $p]]]],
            'repeater label' => ['<x-panel.repeater name="f" :fields="$f" :label="$p" />', ['p' => $p, 'f' => $name]],
            'repeater hint' => ['<x-panel.repeater name="f" :fields="$f" :hint="$p" />', ['p' => $p, 'f' => $name]],
            'add label' => ['<x-panel.repeater name="f" :fields="$f" :add-label="$p" />', ['p' => $p, 'f' => $name]],
        ];
    }

    #[DataProvider('escapePoints')]
    public function test_a_text_of_the_caller_is_escaped_at_every_point_never_run(string $template, array $data): void
    {
        $html = Blade::render($template, $data);

        $this->assertStringNotContainsString('<b id="xss">', $html);
        $this->assertStringContainsString('&lt;b id=&quot;xss&quot;&gt;', $html, 'the text is still shown, escaped');
    }

    public function test_the_save_side_keeps_the_order_drops_empty_rows_and_unknown_keys(): void
    {
        $input = [
            '0' => ['id' => '', 'name' => ' First ', 'type' => 'int', 'evil' => 'x'],
            '1' => ['id' => '', 'name' => '', 'type' => 'text'],
            '2' => ['id' => '5', 'name' => 'Third', 'type' => 'text'],
            '3' => 'not a row',
            '4' => ['name' => ['nested']],
        ];

        $this->assertSame([
            ['id' => '', 'name' => 'First', 'type' => 'int'],
            ['id' => '5', 'name' => 'Third', 'type' => 'text'],
        ], RepeaterRows::from($input, ['id', 'name', 'type'], 'name'));
        $this->assertSame([], RepeaterRows::from('nope', ['name']));
        $this->assertSame([['name' => 'a']], RepeaterRows::from([['name' => 'a'], ['name' => '']], ['name']));
    }

    public function test_a_new_row_without_an_id_is_kept_when_decides_is_not_given(): void
    {
        $input = [['id' => '', 'name' => 'New one', 'type' => 'text'], ['id' => '4', 'name' => 'Old', 'type' => 'text'], ['id' => '', 'name' => '', 'type' => 'text']];

        $this->assertSame(['New one', 'Old'], array_column(RepeaterRows::from($input, ['id', 'name', 'type']), 'name'), 'the id never decides: the first key that is not id does');
        $this->assertSame(['New one', 'Old'], array_column(RepeaterRows::from($input, ['type', 'id', 'name'], 'name'), 'name'));
    }

    public function test_the_id_is_refused_as_the_deciding_key(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        RepeaterRows::from([['id' => '1']], ['id', 'name'], 'id');
    }

    public function test_an_id_of_another_entity_is_blanked(): void
    {
        $rows = RepeaterRows::from([['id' => '5', 'name' => 'Mine'], ['id' => '99', 'name' => 'Someone elses'], ['id' => '', 'name' => 'New']], ['id', 'name']);

        $this->assertSame(['5', '', ''], array_column(RepeaterRows::own($rows, [5, 6]), 'id'), 'only the entity\'s own ids stay');
        $this->assertSame(['Mine', 'Someone elses', 'New'], array_column(RepeaterRows::own($rows, [5, 6]), 'name'), 'the rows themselves are kept');
    }
}
