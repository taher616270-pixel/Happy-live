<?php

namespace Modules\Vip\Tests\Feature\Admin;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\UserGridFilters;
use App\Models\User;
use Encore\Admin\Grid;
use Tests\TestCase;

/**
 * The user grids draw the filters features registered in the place 'users.filter' and nothing else: a grid without any registration has
 * only its own filters, an entry shows on the grids it lists, and a feature that is not installed leaves no trace.
 */
class UserGridFiltersPlaceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PanelSlots::flush();
    }

    protected function tearDown(): void
    {
        PanelSlots::flush();
        parent::tearDown();
    }

    /** @return list<string> the columns / labels of the filters the place drew on a grid */
    private function drawn(string $grid): array
    {
        $table = new Grid(new User());
        $table->filter(function ($filter) use ($grid) {
            $filter->disableIdFilter();
            app(UserGridFilters::class)->apply($filter, $grid);
        });

        $mine = array_filter($table->getFilter()->filters(), fn ($f) => $f->getColumn() !== 'id');

        return array_values(array_map(fn ($f) => get_class($f) . ':' . ($f->getColumn() ?: $f->getLabel()), $mine));
    }

    public function test_a_grid_with_nothing_registered_draws_nothing(): void
    {
        $this->assertSame([], $this->drawn('users'));
    }

    public function test_an_entry_is_drawn_only_on_the_grids_it_lists(): void
    {
        PanelSlots::register('users.filter', 'one', 'owner_a', [
            'kind' => 'select', 'column' => 'level_id', 'label' => 'Level', 'options' => fn (): array => [0 => 'none', 7 => 'seven'], 'grids' => ['users', 'free-users'],
        ]);
        PanelSlots::register('users.filter', 'two', 'owner_b', [
            'kind' => 'where', 'label' => 'Other box', 'apply' => fn ($q, string $input) => $q->where('name', $input), 'grids' => ['users'],
        ]);

        $this->assertCount(2, $this->drawn('users'));
        $this->assertCount(1, $this->drawn('free-users'));
        $this->assertSame([], $this->drawn('portal-users'));
        $this->assertSame([], $this->drawn('a-grid-nobody-lists'));
    }

    public function test_the_where_box_hands_the_typed_input_to_the_feature(): void
    {
        $seen = [];
        PanelSlots::register('users.filter', 'box', 'owner_a', [
            'kind' => 'where', 'label' => 'Box', 'apply' => function ($q, string $input) use (&$seen) {
                $seen[] = $input;

                return $q->where('name', $input);
            }, 'grids' => ['users'],
        ]);

        $table = new Grid(new User());
        $table->filter(function ($filter) {
            $filter->disableIdFilter();
            app(UserGridFilters::class)->apply($filter, 'users');
        });
        $filter = collect($table->getFilter()->filters())->first(fn ($f) => $f instanceof \Encore\Admin\Grid\Filter\Where);

        $condition = $filter->condition([$filter->getColumn() => 'typed']);
        $sql = User::query()->where($condition['where'][0])->toSql();

        $this->assertSame(['typed'], $seen, 'the feature got what was typed');
        $this->assertStringContainsString('`name` = ?', $sql, 'and its condition is the one on the grid query');
        $this->assertNull($filter->condition([$filter->getColumn() => null]), 'nothing typed: no condition');
    }

    public function test_the_vip_fills_it_at_boot(): void
    {
        // the real providers registered at boot (PanelSlots was flushed above, so boot them again the way the app does)
        \Modules\Vip\Providers\VipServiceProvider::registerFeatureCalls();

        $this->assertNotNull(PanelSlots::get('users.filter', 'vip'));
        $this->assertSame(['users', 'portal-users', 'free-users'], PanelSlots::get('users.filter', 'vip')['grids']);
    }
}
