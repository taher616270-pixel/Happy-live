<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Grid\KitEmpty;
use Encore\Admin\Grid;
use Illuminate\Http\Request;
use Tests\TestCase;

/** An empty table tells the admin what to do ("Nothing here yet" + the add link) instead of a bare "No data available"; a filtered one says no results + clear. */
class PanelEmptyGridGuidesTest extends TestCase
{
    private function grid(bool $create = true): Grid
    {
        $grid = new Grid(new \App\Models\User());
        $grid->column('id', 'ID');
        $grid->setResource('/admin/things');
        $create || $grid->disableCreateButton();

        return $grid;
    }

    private function render(Grid $grid, array $query = []): string
    {
        $this->app->instance('request', Request::create('/admin/things', 'GET', $query));

        return view('admin::grid.empty-grid', ['grid' => $grid])->render();
    }

    public function test_a_table_with_a_create_button_guides_to_it(): void
    {
        $html = $this->render($this->grid());

        $this->assertStringContainsString('Nothing here yet', $html);
        $this->assertStringContainsString('href="/admin/things/create"', $html);
        $this->assertStringNotContainsString('No data available', $html);
    }

    public function test_a_screen_can_say_it_in_its_own_words(): void
    {
        $grid = $this->grid();
        KitEmpty::set($grid, 'No gifts yet', 'Add a gift and it shows here.', '/admin/gifts/create', 'Add a gift');
        $html = $this->render($grid);

        $this->assertStringContainsString('No gifts yet', $html);
        $this->assertStringContainsString('Add a gift and it shows here.', $html);
        $this->assertStringContainsString('Add a gift</span>', $html);
        $this->assertStringContainsString('/admin/gifts/create', $html);
    }

    public function test_the_create_button_says_add_in_arabic(): void
    {
        app()->setLocale('ar');

        $this->assertSame('إضافة', trans('admin.new'));
        $this->assertStringContainsString('إضافة</span>', $this->render($this->grid()));
    }

    public function test_an_unsafe_add_link_is_not_drawn(): void
    {
        $grid = $this->grid(false);
        KitEmpty::set($grid, 'No gifts yet', null, 'javascript:alert(1)', 'Add');

        $this->assertStringNotContainsString('javascript:', $this->render($grid));
    }

    public function test_a_table_without_a_create_button_keeps_the_plain_line(): void
    {
        $html = $this->render($this->grid(false));

        $this->assertStringContainsString('No data available', $html);
    }

    public function test_a_filtered_table_says_no_results_with_a_clear_link(): void
    {
        $html = $this->render($this->grid(), ['name' => 'zzz', 'page' => 2]);

        $this->assertStringContainsString('No results match these filters', $html);
        $this->assertStringNotContainsString('Nothing here yet', $html);
        $this->assertTrue(KitEmpty::isFiltered(['name' => 'x']));
        $this->assertFalse(KitEmpty::isFiltered(['page' => '2', 'per_page' => '20', '_pjax' => '#c']));
    }

    public function test_a_tab_is_not_a_filter_and_a_screen_can_name_more_navigation_keys(): void
    {
        $this->assertFalse(KitEmpty::isFiltered(['tab' => 'levels', 'page' => '1']));
        $this->assertTrue(KitEmpty::isFiltered(['tab' => 'levels', 'name' => 'x']));
        $this->assertFalse(KitEmpty::isFiltered(['view' => 'archived'], ['view']));
        $this->assertTrue(KitEmpty::isFiltered(['view' => 'archived']));
    }

    public function test_clear_filters_keeps_the_tab_and_the_screens_own_keys(): void
    {
        $this->assertSame('/l?tab=gravity', KitEmpty::clearUrl('/l', ['tab' => 'gravity', 'name' => 'x', 'page' => '3', '_pjax' => '#c']));
        $this->assertSame('/l?view=archived', KitEmpty::clearUrl('/l', ['view' => 'archived', 'name' => 'x'], ['view']));
        $this->assertSame('/l', KitEmpty::clearUrl('/l', ['name' => 'x']));

        $html = $this->render($this->grid(), ['tab' => 'gravity', 'name' => 'zzz']);
        $this->assertStringContainsString('?tab=gravity"', $html);
        $this->assertStringNotContainsString('name=zzz"', $html);
    }

    public function test_a_scope_is_a_filter_and_clear_drops_it(): void
    {
        $this->assertTrue(KitEmpty::isFiltered(['_scope_' => 'active']));
        $this->assertSame('/l?tab=a', KitEmpty::clearUrl('/l', ['tab' => 'a', '_scope_' => 'active']));
    }

    public function test_an_underscore_t_is_not_a_navigation_key_but_export_is(): void
    {
        $this->assertTrue(KitEmpty::isFiltered(['_t' => '1']));
        $this->assertFalse(KitEmpty::isFiltered(['_export_' => 'all']));
    }

    /** the strip of the store (?type=), the gifts and levels (?filter=), the support inbox (?status=): the kit's own tabs say which key they switch */
    public function test_a_kit_tab_strip_names_its_own_key_whatever_it_is_called(): void
    {
        foreach (['type', 'filter', 'status'] as $key) {
            $this->app->instance('request', Request::create('/admin/things', 'GET', [$key => '7', 'name' => 'zzz']));
            view('panel.partials.pill-tab-strip', ['tabs' => [
                ['name' => 'All', 'url' => '/admin/things?name=zzz', 'active' => false],
                ['name' => 'A', 'url' => '/admin/things?' . $key . '=4&name=zzz', 'active' => false],
                ['name' => 'B', 'url' => '/admin/things?' . $key . '=7&name=zzz', 'active' => true],
            ]])->render();

            $this->assertTrue(KitEmpty::isFiltered(['name' => 'zzz']), $key);
            $this->assertFalse(KitEmpty::isFiltered([$key => '7']), $key);
            $this->assertSame('/l?' . $key . '=7', KitEmpty::clearUrl('/l', [$key => '7', 'name' => 'zzz']), $key);
            $html = view('admin::grid.empty-grid', ['grid' => $this->grid()])->render();
            $this->assertStringContainsString('?' . $key . '=7"', $html, $key);
            $this->assertStringNotContainsString('name=zzz"', $html, $key);
            $this->assertFalse(KitEmpty::isFiltered(['name' => '']), $key);
        }
    }

    public function test_the_same_key_is_a_filter_when_no_tab_strip_names_it(): void
    {
        $this->app->instance('request', Request::create('/admin/things', 'GET', ['type' => '7']));

        $this->assertTrue(KitEmpty::isFiltered(['type' => '7']));
    }

    public function test_a_pane_strip_and_a_one_tab_strip_name_nothing(): void
    {
        $this->app->instance('request', Request::create('/admin/things'));
        \Illuminate\Support\Facades\Blade::render('<x-panel.tabs><x-panel.tab pane="a">A</x-panel.tab><x-panel.tab pane="b">B</x-panel.tab></x-panel.tabs><x-panel.tabs><x-panel.tab href="/x?type=1">A</x-panel.tab></x-panel.tabs>');

        $this->assertTrue(KitEmpty::isFiltered(['type' => '1']));
    }

    public function test_the_panel_language_is_not_a_filter_and_clear_keeps_it(): void
    {
        $this->assertFalse(KitEmpty::isFiltered(['locale' => 'en', 'tab' => 'a']));
        $this->assertTrue(KitEmpty::isFiltered(['locale' => 'en', 'name' => 'x']));
        $this->assertSame('/l?locale=en&tab=a', KitEmpty::clearUrl('/l', ['locale' => 'en', 'tab' => 'a', 'name' => 'x']));

        $html = $this->render($this->grid(), ['locale' => 'en']);
        $this->assertStringNotContainsString('No results match these filters', $html);
        $html = $this->render($this->grid(), ['locale' => 'en', 'name' => 'zzz']);
        $this->assertStringContainsString('locale=en"', $html);
        $this->assertStringNotContainsString('name=zzz"', $html);
    }

    public function test_the_enable_column_title_says_status_in_arabic(): void
    {
        app()->setLocale('ar');

        $this->assertSame('الحالة', __('enable'), 'a column of on/off switches is titled by what it is, not by its two states');
    }
}
