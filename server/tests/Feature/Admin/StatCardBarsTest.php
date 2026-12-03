<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** The stat tile draws small columns (bars) in the place of the trend line, and the period tile keeps its icon beside the label. */
class StatCardBarsTest extends TestCase
{
    public function test_bars_draw_one_column_per_number_and_the_tallest_fills_the_box(): void
    {
        $html = Blade::render('<x-panel.stat-card label="Messages" value="9" icon="fa fa-comments" delta="+6%" hint="vs last week" :bars="[2,4,8]" />');
        $this->assertSame(3, substr_count($html, '<rect '));
        $this->assertStringContainsString('pnl-stat__spark--bars', $html);
        $this->assertStringContainsString('height="26"', $html);
        $this->assertStringNotContainsString('<polyline', $html);
        $this->assertStringContainsString('pnl-delta', $html);
    }

    public function test_one_number_draws_no_bars_and_bars_win_over_the_line(): void
    {
        $this->assertStringNotContainsString('<rect', Blade::render('<x-panel.stat-card label="A" value="1" :bars="[5]" />'));
        $both = Blade::render('<x-panel.stat-card label="A" value="1" :bars="[1,2]" :spark="[1,2,3]" />');
        $this->assertStringContainsString('<rect', $both);
        $this->assertStringNotContainsString('<polyline', $both);
    }

    public function test_the_period_tile_keeps_its_icon_beside_the_label(): void
    {
        $html = Blade::render('<x-panel.stat-card label="New" icon="fa fa-user-plus" :periods="[\'d\' => \'Day\', \'w\' => \'Week\']" />');
        $this->assertStringContainsString('pnl-stat__lead', $html);
        $this->assertStringContainsString('data-p="w"', $html);
        $this->assertStringNotContainsString('pnl-stat__lead', Blade::render('<x-panel.stat-card label="New" :periods="[\'d\' => \'Day\']" />'));
    }
}
