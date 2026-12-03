<?php

namespace Tests\Feature\Admin;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The sidebar row's count (PanelSlots 'menu.row_badge', 2026-11-21): a feature shows how many new things wait behind its row. Without a slot the row is the very
 * same HTML; with one the count follows the title (99+ above 99, nothing at zero); the partial itself asks the database nothing for it (the feature's count
 * answers from its own cache).
 */
final class MenuRowBadgeSlotTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const URI = 'qa-badge-row';

    protected function setUp(): void
    {
        parent::setUp();
        $id = DB::table('admin_users')->insertGetId(['email' => 'qa-badge-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-Badge', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    protected function tearDown(): void
    {
        PanelSlots::forget('menu.row_badge', self::URI);
        parent::tearDown();
    }

    private function render(): string
    {
        $items = [['id' => 9101, 'title' => 'QA Badge Row', 'uri' => self::URI, 'icon' => 'fa-bars', 'children' => []]];

        return Blade::render("@each('vendor.admin.partials.menu', \$items, 'item')", ['items' => $items]);
    }

    private function badge(int $count): void
    {
        PanelSlots::register('menu.row_badge', self::URI, 'payment_gateways', ['count' => fn (): int => $count]);
    }

    public function test_without_a_slot_or_at_zero_the_row_is_the_same_html(): void
    {
        $plain = $this->render();
        $this->assertStringContainsString('QA Badge Row', $plain, 'the row is drawn');
        $this->assertStringNotContainsString('crs-badge', $plain);

        $this->badge(0);
        $this->assertSame($plain, $this->render(), 'a count of zero draws exactly what no slot draws');
    }

    public function test_a_count_follows_the_title_and_a_large_one_is_99_plus(): void
    {
        $this->badge(3);
        $this->assertMatchesRegularExpression('#<span class="crs-title">QA Badge Row</span> <span class="crs-badge">3</span></a>#', $this->render());

        $this->badge(150);
        $this->assertStringContainsString('<span class="crs-badge">99+</span>', $this->render());
    }

    public function test_a_count_that_throws_draws_the_row_without_a_badge_and_the_page_stands(): void
    {
        $plain = $this->render();
        PanelSlots::register('menu.row_badge', self::URI, 'payment_gateways', ['count' => function (): int {
            throw new \RuntimeException('QA: the feature behind the row is broken');
        }]);

        $this->assertSame($plain, $this->render(), 'a feature whose count fails costs its badge, never the panel page');
    }

    public function test_the_row_count_costs_the_partial_no_query(): void
    {
        $calls = 0;
        PanelSlots::register('menu.row_badge', self::URI, 'payment_gateways', ['count' => function () use (&$calls): int {
            $calls++;

            return 4;
        }]);

        $this->render(); // warm what the partial and the slot read once per worker (the switch of the owner is remembered)
        $calls = 0;
        DB::enableQueryLog();
        DB::flushQueryLog();
        $with = $this->render();
        $queriesWith = count(DB::getQueryLog());
        PanelSlots::forget('menu.row_badge', self::URI);
        DB::flushQueryLog();
        $this->render();
        $queriesWithout = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertStringContainsString('<span class="crs-badge">4</span>', $with);
        $this->assertSame(1, $calls, 'the count is asked once per drawn row');
        $this->assertSame($queriesWithout, $queriesWith, 'the slot adds no query of its own to the menu');
    }
}
