<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Encore\Admin\Grid;
use Encore\Admin\Grid\Displayers\SwitchDisplay;
use Tests\Support\ProbesPanelPage;
use Tests\TestCase;

/**
 * The panel kit audit of 2026-11-23 (K1): `$grid->column(...)->switch($states)` drew laravel-admin's bootstrap-switch (a "yes" on a green block, a script
 * per cell) on Word filter, Countries, Emojis, Room categories, Store and more. Every grid on/off column is drawn by the engine's SwitchDisplay through
 * the view admin::grid.inline-edit.switch, so the base's copy of that view is the kit switch that panel-kit.js saves ([data-ajax-toggle]) with the engine's
 * own inline edit: no module file changes. The values a page gave for on and off are what is sent.
 */
class PanelGridSwitchIsTheKitSwitchTest extends TestCase
{
    use ProbesPanelPage;

    private const STATES = ['on' => ['value' => 'yes', 'text' => 'Open', 'color' => 'success'], 'off' => ['value' => 'no', 'text' => 'Closed', 'color' => 'danger']];

    private function draw(mixed $value, array $states = self::STATES): string
    {
        $grid = new Grid(new User());
        $column = $grid->column('is_active', 'Is active');

        return (string) (new SwitchDisplay($value, $grid, $column, (object) ['id' => 7]))->display($states);
    }

    public function test_the_grid_switch_column_is_drawn_by_the_engine_displayer_this_view_belongs_to(): void
    {
        $source = (string) file_get_contents(base_path('vendor/encore/laravel-admin/src/Grid/Column/InlineEditing.php'));
        $this->assertStringContainsString('return $this->displayUsing(Displayers\\SwitchDisplay::class, [$states]);', $source, '->switch() is the engine SwitchDisplay');
        $this->assertStringContainsString("'admin::grid.inline-edit.switch'", (string) file_get_contents(base_path('vendor/encore/laravel-admin/src/Grid/Displayers/SwitchDisplay.php')));
        $this->assertStringEndsWith('resources/views/vendor/admin/grid/inline-edit/switch.blade.php', str_replace('\\', '/', view('admin::grid.inline-edit.switch')->getPath()), 'the base view wins over the engine one');
    }

    public function test_it_draws_the_kit_switch_with_the_values_the_page_gave_and_no_script(): void
    {
        $on = $this->draw('yes');
        $off = $this->draw('no');

        foreach ([$on, $off] as $html) {
            $this->assertStringContainsString('class="pnl-switch"', $html);
            $this->assertStringContainsString('data-ajax-toggle', $html);
            $this->assertStringContainsString('data-on="yes"', $html);
            $this->assertStringContainsString('data-off="no"', $html);
            $this->assertStringContainsString('data-method="POST"', $html);
            $this->assertStringContainsString('data-params=\'{"_method":"PUT","_edit_inline":1}\'', $html);
            $this->assertStringContainsString('aria-label="Open"', $html);
            $this->assertMatchesRegularExpression('~data-url="[^"]*/7"~', $html, 'the row\'s own resource address');
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('bootstrapSwitch', $html);
        }
        $this->assertMatchesRegularExpression('~aria-label="Open"\s+data-name-from-cell\s+checked>~', $on);
        $this->assertDoesNotMatchRegularExpression('~\schecked>~', $off);
        $this->assertStringContainsString('title="Open"', $on);
        $this->assertStringContainsString('title="Closed"', $off);
    }

    /** a grid row the way the grid draws it: the cells carry data-label (the column's label) */
    private function row(string $value = 'no'): string
    {
        return '<div class="pnl-card pnl-card--flush grid-box"><div class="pnl-tablewrap"><table class="table pnl-table pnl-table--stack"><thead><tr><th>Name</th><th>Status</th></tr></thead><tbody>'
            . '<tr><td data-label="Name"><span id="txt">Albania</span></td><td data-label="Status" id="cell">' . $this->draw($value) . '</td></tr></tbody></table></div></div>';
    }

    /** Khaled on K1: named after its column for a screen reader, on the middle of the cell like the row's text, and a 44px touch area on a phone. */
    #[\PHPUnit\Framework\Attributes\Group('needs:browser')]
    public function test_it_is_named_after_its_column_sits_on_the_middle_of_the_row_and_has_a_touch_area_on_a_phone(): void
    {
        $probe = '() => { const box = document.querySelector("#cell input"), sw = box.closest(".pnl-switch").getBoundingClientRect(), t = document.getElementById("txt").getBoundingClientRect();'
            . ' const cx = sw.left + sw.width / 2, cy = sw.top + sw.height / 2;'
            . ' const hit = (x, y) => { const e = document.elementFromPoint(x, y); return !!(e && e.closest(".pnl-switch") === box.closest(".pnl-switch")); };'
            . ' return { name: box.getAttribute("aria-label"), role: box.getAttribute("role"), checked: box.checked, middle: Math.abs(cy - (t.top + t.height / 2)), h: Math.round(sw.height),'
            . ' hitAbove: hit(cx, cy - 20), hitBeside: hit(cx + sw.width / 2 + 3, cy) }; }';

        $out = $this->probePanelPage($this->row('yes'), $probe, '1200,390', ['head-js', 'public/js/panel-kit.js']);

        $this->assertSame('Status', $out['1200']['name'], 'the column, not the "yes" of the page');
        $this->assertSame('switch', $out['1200']['role']);
        $this->assertTrue($out['1200']['checked']);
        $this->assertLessThanOrEqual(1.5, $out['1200']['middle'], 'the switch is on the middle line of the row text');
        $this->assertFalse($out['1200']['hitAbove'], 'no oversized area on a desktop');
        $this->assertTrue($out['390']['hitAbove'], 'a phone touches it 20px above its middle (44px area)');
        $this->assertTrue($out['390']['hitBeside']);
        $this->assertSame(20, $out['390']['h'], 'the switch itself keeps its size: the row does not grow');
    }

    public function test_the_default_states_send_one_and_zero(): void
    {
        $html = $this->draw(1, []);

        $this->assertStringContainsString('data-on="1"', $html);
        $this->assertStringContainsString('data-off="0"', $html);
        $this->assertMatchesRegularExpression('~\schecked>~', $html, 'the engine\'s own comparison (1 == true / "1")');
    }

    /** The behaviour in a real Chrome: panel-kit.js sends what the cell says, and puts the switch back when the save fails. */
    #[\PHPUnit\Framework\Attributes\Group('needs:browser')]
    public function test_a_click_saves_the_page_values_and_a_refused_save_puts_the_switch_back(): void
    {
        $probe = 'async () => {'
            . ' const wait = (ms) => new Promise((r) => setTimeout(r, ms)); const sent = []; let answer = "ok"; window.LA = { token: "csrf-1" };'
            . ' jQuery.ajax = (o) => { sent.push({ method: o.method, url: o.url, data: Object.assign({}, o.data), accept: o.headers && o.headers.Accept });'
            . '   setTimeout(() => answer === "ok" ? o.success({ status: true, message: "Saved" }) : o.error({ responseJSON: { errors: { is_active: ["The value is refused."] } } }), 10); };'
            . ' const box = document.querySelector("#cell input"); box.click(); await wait(100); const afterOn = box.checked;'
            . ' box.click(); await wait(100); const afterOff = box.checked;'
            . ' answer = "refused"; box.click(); await wait(100);'
            . ' return { sent, afterOn, afterOff, afterRefused: box.checked, disabled: box.disabled, toast: [...document.querySelectorAll(".pnl-toast")].map((t) => t.textContent).join(" | ") }; }';

        $m = $this->probePanelPage($this->row(), $probe, '1200', ['head-js', 'public/js/panel-kit.js'])['1200'];

        $this->assertCount(3, $m['sent']);
        $this->assertSame('POST', $m['sent'][0]['method']);
        $this->assertStringEndsWith('/7', $m['sent'][0]['url']);
        $this->assertSame(['_token' => 'csrf-1', '_method' => 'PUT', '_edit_inline' => 1, 'is_active' => 'yes'], $m['sent'][0]['data'], 'on = the page\'s value for on, with the engine\'s inline edit');
        $this->assertSame('no', $m['sent'][1]['data']['is_active'], 'off = the page\'s value for off');
        $this->assertSame('application/json', $m['sent'][0]['accept']);
        $this->assertTrue($m['afterOn']);
        $this->assertFalse($m['afterOff']);
        $this->assertFalse($m['afterRefused'], 'a refused save puts the switch back');
        $this->assertFalse($m['disabled']);
        $this->assertStringContainsString('The value is refused.', $m['toast'], 'the engine\'s 422 errors are the toast');
    }
}
