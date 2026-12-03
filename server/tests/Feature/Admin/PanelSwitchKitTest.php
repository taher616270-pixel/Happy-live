<?php

namespace Tests\Feature\Admin;

use App\Helpers\Common;
use Encore\Admin\Form;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** $form->switch() is the kit switch row (spec 11-11): one row, the label at the start and the switch at the end, the saved value still Common::getSwitchStates(). */
class PanelSwitchKitTest extends TestCase
{
    private function probe(): Model
    {
        Schema::dropIfExists('ayman_switch_probe');
        Schema::create('ayman_switch_probe', function ($t) {
            $t->id();
            $t->string('name')->nullable();
            $t->tinyInteger('enable')->default(1);
            $t->tinyInteger('music_gift')->default(0);
        });

        return new class extends Model {
            protected $table = 'ayman_switch_probe';
            public $timestamps = false;
            protected $guarded = [];
        };
    }

    private function form(Model $model): Form
    {
        $form = new Form($model);
        $form->text('name', 'Name');
        $form->switch('enable', 'Status')->states(Common::getSwitchStates())->default(1)->help('Shown in the app');
        $form->switch('music_gift', 'Music gift')->states(Common::getSwitchStates());

        return $form;
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('ayman_switch_probe');
        parent::tearDown();
    }

    public function test_the_states_are_still_on_one_and_off_zero(): void
    {
        $states = Common::getSwitchStates();

        $this->assertSame(1, $states['on']['value']);
        $this->assertSame(0, $states['off']['value']);
    }

    public function test_a_switch_is_drawn_as_the_kit_row_with_a_real_checkbox_and_the_on_off_hidden_input(): void
    {
        $model = $this->probe();
        $model->forceFill(['enable' => 1, 'music_gift' => 0])->save();
        $html = $this->form($model::query()->first() ?? $model)->edit($model->id)->render();

        $this->assertStringNotContainsString('bootstrap-switch', $html);
        $this->assertSame(2, substr_count($html, 'class="pnl-switchrow pnl-field'));
        $this->assertMatchesRegularExpression('#<input type="checkbox" id="enable"[^>]*role="switch"[^>]*checked#', $html, 'on -> checked');
        $this->assertDoesNotMatchRegularExpression('#id="music_gift"[^>]*checked#', $html, 'off -> not checked');
        $this->assertMatchesRegularExpression('#<input type="hidden"[^>]*name="enable" value="on"#', $html);
        $this->assertMatchesRegularExpression('#<input type="hidden"[^>]*name="music_gift" value="off"#', $html);
        $this->assertStringContainsString('id="enable-d"', $html, 'the help is described to the switch');
    }

    public function test_the_state_is_saved_both_ways(): void
    {
        $model = $this->probe();

        foreach ([['on', 'off', 1, 0], ['off', 'on', 0, 1]] as [$a, $b, $ea, $eb]) {
            $this->app->instance('request', Request::create('/x', 'POST', ['name' => 'n', 'enable' => $a, 'music_gift' => $b]));
            $this->form($model)->store();
            $row = \DB::table('ayman_switch_probe')->orderByDesc('id')->first();
            $this->assertSame([$ea, $eb], [(int) $row->enable, (int) $row->music_gift]);
        }
    }

    public function test_the_kit_css_is_the_spec(): void
    {
        $css = file_get_contents(public_path('css/panel-kit.css'));

        $this->assertStringContainsString('--w:44px;--h:24px;--k:18px', $css);
        $this->assertStringContainsString('--w:36px;--h:20px;--k:14px', $css);
        $this->assertStringContainsString('.pnl-fgrid>.pnl-switchrow{grid-column:1/-1;max-width:calc((100% - 24px)/2)}', $css, 'the row is as wide as a field column');
        $this->assertStringContainsString('border:2px solid var(--text-secondary)', $css);
        $this->assertStringContainsString('input:focus-visible+i{outline:2px solid var(--accent-edge)', $css);
        $this->assertStringNotContainsString('left:', substr($css, strpos($css, '.pnl-switchrow{'), 4000), 'the switch is moved with logical properties');
    }

    public function test_the_tick_and_the_focus_ring_are_the_accent_edge_and_there_is_no_undefined_switch_token(): void
    {
        $css = file_get_contents(public_path('css/panel-kit.css'));
        preg_match_all('/[^{}]*\.pnl-switch[^{}]*\{[^{}]*\}/', $css, $rules);
        $all = implode("
", $rules[0]);

        $this->assertStringNotContainsString('--switch-on', $css, 'a token nobody defines');
        $this->assertMatchesRegularExpression('#\.pnl-switch i::after\{[^}]*border:solid var\(--accent-edge\)#', $all, 'the tick');
        $this->assertMatchesRegularExpression('#input:checked\+i::after\{[^}]*border-color:var\(--accent-edge\)#', $all, 'the checked tick');
        $this->assertMatchesRegularExpression('#input:checked\+i\{[^}]*border-color:var\(--accent-edge\)#', $all, 'the on track has an edge line (1.4.11)');
        $this->assertDoesNotMatchRegularExpression('#(?:i::after|focus-visible\+i)\{[^}]*(?:solid|border-color:|outline:[^;]*)\s*var\(--accent\)#', $all, 'the raw brand colour is a pastel: 1.4:1');
    }
}
