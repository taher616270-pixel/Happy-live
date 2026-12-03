<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use Tests\Feature\Regression\RegressionTestCase;

use App\Admin\Support\UserGridColumns;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;

/**
 * W5-70 (user_grid_columns slot): a feature adds a column to the panel's user lists through UserGridColumns, and the screens
 * draw it without naming the feature. The screen filter runs before the capability; an absent capability means no column.
 */
class UserGridColumnsSlotTest extends RegressionTestCase
{
    use RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        UserGridColumns::flush();
    }

    protected function tearDown(): void
    {
        UserGridColumns::flush();
        parent::tearDown();
    }

    /** a grid that records the columns the slot adds */
    private function grid(): object
    {
        return new class {
            public array $columns = [];

            public function column(string $key, string $label): object
            {
                $col = new class($key, $label) {
                    public ?\Closure $display = null;
                    public ?string $style = null;

                    public function __construct(public string $key, public string $label)
                    {
                    }

                    public function display(\Closure $c): static
                    {
                        $this->display = $c;

                        return $this;
                    }

                    public function style(string $s): static
                    {
                        $this->style = $s;

                        return $this;
                    }
                };
                $this->columns[] = $col;

                return $col;
            }
        };
    }

    private function admin(array $can): object
    {
        return new class($can) {
            public function __construct(private array $can)
            {
            }

            public function can(string $p): bool
            {
                return in_array($p, $this->can, true);
            }
        };
    }

    private function keys(object $grid): array
    {
        return array_map(fn ($c) => $c->key, $grid->columns);
    }

    public function test_a_registered_column_is_added_with_its_label_display_and_style(): void
    {
        UserGridColumns::register('qa-col', 'qa', 'QA label', fn () => 'x', null, null, 50, 'white-space: nowrap;');
        $g = $this->grid();
        UserGridColumns::apply($g, 'users', $this->admin([]));

        $this->assertSame(['qa-col'], $this->keys($g));
        $this->assertSame('QA label', $g->columns[0]->label);
        $this->assertSame('white-space: nowrap;', $g->columns[0]->style);
        $this->assertSame('x', ($g->columns[0]->display)());
    }

    public function test_a_closure_label_is_resolved_at_render_time_not_at_registration(): void
    {
        $lang = 'en';
        UserGridColumns::register('qa-lbl', 'qa', function () use (&$lang) {
            return 'label in ' . $lang;
        }, fn () => 'x');
        UserGridColumns::register('qa-str', 'qa', 'date', fn () => 'x');   // a string that happens to be a PHP function name is just a key
        $lang = 'ar';

        $g = $this->grid();
        UserGridColumns::apply($g, 'users', $this->admin([]));
        $this->assertSame(['label in ar', 'date'], array_map(fn ($c) => $c->label, $g->columns));
    }

    public function test_a_string_label_is_a_translation_key_resolved_in_the_language_at_render_time(): void
    {
        UserGridColumns::register('qa-key', 'qa', 'Charge', fn () => 'x');   // registered while the default language is on
        $before = app()->getLocale();

        try {
            app()->setLocale('ar');
            $g = $this->grid();
            UserGridColumns::apply($g, 'users', $this->admin([]));
            $this->assertSame('شحن الكوينز', $g->columns[0]->label, 'the admin language at render time, not the boot one');

            app()->setLocale('en');
            $g = $this->grid();
            UserGridColumns::apply($g, 'users', $this->admin([]));
            $this->assertSame('Coin Recharge', $g->columns[0]->label);
        } finally {
            app()->setLocale($before);
        }
    }

    public function test_the_screen_filter_runs_before_the_capability_and_null_means_every_screen(): void
    {
        UserGridColumns::register('qa-users-only', 'qa', 'a', fn () => 'a', null, ['users'], 10);
        UserGridColumns::register('qa-everywhere', 'qa', 'b', fn () => 'b', null, null, 20);

        foreach (['users' => ['qa-users-only', 'qa-everywhere'], 'free-users' => ['qa-everywhere'], 'users-family' => ['qa-everywhere']] as $screen => $expected) {
            foreach ([$this->admin(['*']), $this->admin([])] as $who) {
                $g = $this->grid();
                UserGridColumns::apply($g, $screen, $who);
                $this->assertSame($expected, $this->keys($g), "screen {$screen}");
            }
        }
    }

    public function test_the_admin_needs_any_listed_capability_or_the_wildcard_and_nothing_means_no_column(): void
    {
        UserGridColumns::register('qa-gated', 'qa', 'g', fn () => 'g', ['qa-add', 'qa-history']);

        foreach ([[['qa-add'], true], [['qa-history'], true], [['*'], true], [[], false], [['qa-other'], false]] as [$can, $sees]) {
            $g = $this->grid();
            UserGridColumns::apply($g, 'users', $this->admin($can));
            $this->assertSame($sees ? ['qa-gated'] : [], $this->keys($g), implode(',', $can));
        }
        $g = $this->grid();
        UserGridColumns::apply($g, 'users', null);
        $this->assertSame([], $this->keys($g), 'no panel user at all');
    }

    public function test_base_keys_stay_the_bases_and_the_order_is_by_order_then_key(): void
    {
        UserGridColumns::register('custom_button2', 'qa', 'shadow', fn () => 's');
        UserGridColumns::register('qa-b', 'qa', 'b', fn () => 'b', null, null, 10);
        UserGridColumns::register('qa-a', 'qa', 'a', fn () => 'a', null, null, 90);
        UserGridColumns::register('qa-c', 'qa', 'c', fn () => 'c', null, null, 10);

        $g = $this->grid();
        UserGridColumns::apply($g, 'users', $this->admin([]));
        $this->assertSame(['qa-b', 'qa-c', 'qa-a'], $this->keys($g));
    }

    /**
     * every column the three user grids draw themselves is the base's (BASE_KEYS) or is reserved by the feature whose list draws it
     * (UserGridColumns::reserve in that feature's provider), or a feature column with the same key would be drawn twice
     */
    public function test_base_keys_cover_every_column_the_three_user_grids_draw(): void
    {
        $this->requireFeatures('AgencyApp', 'Family');
        $missing = [];
        foreach (['UserController', 'FreeUserController', 'UserFamilyController'] as $controller) {
            $lines = file(base_path(match ($controller) {
                'UserFamilyController' => 'Modules/Family/Http/Controllers/web/UserFamilyController.php',
                'FreeUserController' => 'Modules/AgencyApp/Http/Controllers/Admin/FreeUserController.php',
                default => "app/Admin/Controllers/{$controller}.php",
            }));
            $from = null;
            foreach ($lines as $i => $line) {
                if ($from === null && preg_match('/protected function grid\(\)/', $line)) {
                    $from = $i;
                }
                if ($from !== null && str_contains($line, 'return $grid;')) {
                    $to = $i;
                    break;
                }
            }
            $this->assertNotNull($from, $controller);
            foreach (array_slice($lines, $from, $to - $from) as $line) {
                if (preg_match_all("/\\\$grid->column\\(\\s*'([^']+)'/", $line, $m)) {
                    foreach ($m[1] as $key) {
                        if (! in_array($key, UserGridColumns::BASE_KEYS, true) && ! $this->reservedBy($controller, $key) && ! $this->drawnOnAScreenNoFeatureColumnReaches($controller, $key)) {
                            $missing[] = "{$controller}: {$key}";
                        }
                    }
                }
            }
        }
        $this->assertSame([], $missing, 'a base column missing from UserGridColumns::BASE_KEYS');
    }

    /**
     * The free-users list draws its own `coin_balance` (the AgencyApp screen's own money column), and the wallet's slot column of that key belongs to the `users` screen
     * only (CoinBalanceUserList::SCREENS), so the two never meet in one grid. The day the wallet's column reaches `free-users` too, this is a double column and the test is red again.
     */
    private function drawnOnAScreenNoFeatureColumnReaches(string $controller, string $key): bool
    {
        if ($controller !== 'FreeUserController' || $key !== 'coin_balance') {
            return false;
        }
        $slot = \Modules\Wallet\Admin\Support\CoinBalanceUserList::class;

        return ! class_exists($slot) || ! in_array('free-users', $slot::SCREENS, true);
    }

    /** the keys a provider reserves are read from its source: the registry is flushed in setUp, so the boot-time reservations are gone */
    private function reservedBy(string $controller, string $key): bool
    {
        $provider = match ($controller) {
            'UserFamilyController' => 'Modules/Family/Providers/FamilyServiceProvider.php',
            'FreeUserController' => 'Modules/AgencyApp/Providers/AgencyAppServiceProvider.php',
            default => null,
        };
        if ($provider === null || ! preg_match('/UserGridColumns::reserve\(\[([^\]]*)\]/', (string) file_get_contents(base_path($provider)), $m)) {
            return false;
        }

        return in_array($key, array_map(fn ($k) => trim($k, " '\""), explode(',', $m[1])), true);
    }

    public function test_registration_rules(): void
    {
        UserGridColumns::register('qa-x', 'qa', 'x', fn () => 'x');
        UserGridColumns::register('qa-x', 'qa', 'x2', fn () => 'x2');
        $this->assertSame(['qa-x' => 'qa'], UserGridColumns::registered(), 'the same owner again replaces quietly');

        foreach ([
            fn () => UserGridColumns::register('qa-x', 'other', 'x', fn () => 'x'),
            fn () => UserGridColumns::register('Bad Key', 'qa', 'x', fn () => 'x'),
            fn () => UserGridColumns::register('qa-y', 'qa', 'x', fn () => 'x', null, []),
            fn () => UserGridColumns::register('qa-z', 'qa', 'x', fn () => 'x', []),
        ] as $bad) {
            try {
                $bad();
                $this->fail('accepted a bad registration');
            } catch (\LogicException | \InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function adminWith(array $permissionSlugs): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gc-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-GC',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-gc-role-' . uniqid(), ['name' => 'QA GC Role']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissionSlugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    /** every row of the page carries the marker, on any database: the gated column must repeat once per row */
    public function test_the_users_list_draws_the_column_once_per_row_and_only_with_its_capability(): void
    {
        UserGridColumns::register('qa-mark', 'qa', 'Qa mark', fn () => '<i class="qa-row-mark"></i>');
        UserGridColumns::register('qa-gated', 'qa', 'Qa gated', fn () => '<i class="qa-gated-col"></i>', ['qa-col-cap'], ['users']);
        foreach (range(1, 25) as $i) {
            $this->makeUser();   // more rows than one page (20), like a real database
        }
        $this->makeUser(['name' => 'QaRowProbeXyz']);

        $this->actingAs($this->adminWith(['browse-users', 'show-users']), 'admin');
        $html = $this->get('/admin/users')->assertOk()->getContent();
        $rows = substr_count($html, 'qa-row-mark');
        $this->assertGreaterThanOrEqual(1, $rows);
        $this->assertStringContainsString('QaRowProbeXyz', $html);
        $this->assertSame(0, substr_count($html, 'qa-gated-col'), 'without the capability the column is not drawn');

        $this->actingAs($this->adminWith(['browse-users', 'show-users', 'qa-col-cap']), 'admin');
        $html = $this->get('/admin/users')->assertOk()->getContent();
        $this->assertSame($rows, substr_count($html, 'qa-row-mark'));
        $this->assertSame($rows, substr_count($html, 'qa-gated-col'), 'one gated cell per row');
    }

    /** the charge buttons of a page: the kit button carries its own classes first (pnl-btn ...) and the cell's class last, so the cell is found by its class, not by a fixed order */
    private function chargeCells(string $html): int
    {
        return (int) preg_match_all('/class="[^"]*\bcharge_action\b/', $html);
    }

    /** the real consumer: the coin-charge column comes from the payment feature, once per row, and the base no longer draws it */
    public function test_the_charge_column_comes_from_the_payment_feature_once_per_row_and_only_with_its_capability(): void
    {
        $this->assertNotContains('charge', UserGridColumns::BASE_KEYS);
        $this->assertStringNotContainsString('UsersChargeAction', file_get_contents(base_path('app/Admin/Controllers/UserController.php')), 'the base list names no charge class');
        \Modules\PaymentGateways\Providers\PaymentGatewaysServiceProvider::registerUserGridColumns();
        $this->assertSame('payment', UserGridColumns::registered()['charge'] ?? null);
        UserGridColumns::register('qa-mark', 'qa', 'Qa mark', fn () => '<i class="qa-row-mark"></i>');
        foreach (range(1, 25) as $i) {
            $this->makeUser();   // more rows than one page
        }

        $this->actingAs($this->adminWith(['browse-users', 'show-users', 'edit-users']), 'admin');
        $html = $this->get('/admin/users')->assertOk()->getContent();
        $rows = substr_count($html, 'qa-row-mark');
        $this->assertGreaterThanOrEqual(1, $rows);
        $this->assertSame(0, $this->chargeCells($html), 'without the capability, no charge cell');

        // the cell is the charge action's own markup, drawn once per row for an admin who may charge (here '*': the capability
        // logic itself is pinned above on the slot, and by the payment feature's own test)
        $this->actingAs($this->adminWith(['*']), 'admin');
        $html = $this->get('/admin/users')->assertOk()->getContent();
        $this->assertSame($rows, $this->chargeCells($html), 'one charge cell per row');

        $this->actingAs($this->adminWith(['*']), 'admin');
        // the two other lists belong to the agencies and the family features: judged only where they are installed
        $others = ['/admin/free-users' => 'AgencyApp', '/admin/family-users' => 'Family'];
        foreach (array_keys(array_filter($others, fn ($module) => \Nwidart\Modules\Facades\Module::isEnabled($module))) as $url) {
            $this->assertSame(0, $this->chargeCells($this->get($url)->assertOk()->getContent()), "{$url}: the charge column is users-only");
        }
    }

    /** the provider's own boot() must register the column: if that line is dropped the charge column silently vanishes from the users list */
    public function test_the_payment_provider_boot_registers_the_charge_column_in_order_40(): void
    {
        UserGridColumns::flush();
        (new \Modules\PaymentGateways\Providers\PaymentGatewaysServiceProvider($this->app))->boot();
        $this->assertSame('payment', UserGridColumns::registered()['charge'] ?? null);

        UserGridColumns::register('qa-before', 'qa', 'a', fn () => 'a', null, null, 10);
        UserGridColumns::register('qa-after', 'qa', 'b', fn () => 'b', null, null, 90);
        $g = $this->grid();
        UserGridColumns::apply($g, 'users', $this->admin(['*']));
        $this->assertSame(['qa-before', 'charge', 'qa-after'], $this->keys($g), 'order 40 sits between 10 and 90');
        $this->assertSame('white-space: nowrap;', $g->columns[1]->style);

        $g = $this->grid();
        UserGridColumns::apply($g, 'free-users', $this->admin(['*']));
        $this->assertNotContains('charge', $this->keys($g), 'the charge column is users-only');
    }

    /** the same slot on free-users and family-users (their rows need fixtures), and the screen list keeps a users-only column off them */
    public function test_free_and_family_lists_keep_their_rows_and_respect_the_screen_list(): void
    {
        $this->requireFeatures('AgencyApp', 'Family');
        UserGridColumns::register('qa-mark', 'qa', 'Qa mark', fn () => '<i class="qa-row-mark"></i>');
        UserGridColumns::register('qa-users-only', 'qa', 'Qa users only', fn () => '<i class="qa-users-only-col"></i>', null, ['users']);
        $this->makeUser(['name' => 'QaRowProbeXyz', 'type_user' => 0, 'is_host' => 0, 'family_id' => null]);
        $family = \Modules\Family\Database\Factories\FamilyFactory::new()->create();
        $member = $this->makeUser(['name' => 'QaRowProbeFam', 'family_id' => $family->id]);
        \Modules\Family\Database\Factories\FamilyUserFactory::new()->create(['user_id' => $member->id, 'family_id' => $family->id, 'status' => 1]);
        $this->actingAs($this->adminWith(['*']), 'admin');

        foreach (['/admin/free-users' => 'QaRowProbeXyz', '/admin/family-users' => 'QaRowProbeFam'] as $url => $name) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString($name, $html, "{$url}: the row is still on the page");
            $this->assertStringNotContainsString('Undefined', $html);
            $this->assertGreaterThanOrEqual(1, substr_count($html, 'qa-row-mark'), "{$url}: the everywhere column is drawn");
            $this->assertSame(0, substr_count($html, 'qa-users-only-col'), "{$url}: a users-only column is not, even for *");
        }
        $this->assertGreaterThanOrEqual(1, substr_count($this->get('/admin/users')->assertOk()->getContent(), 'qa-users-only-col'));
    }

    public function test_the_three_user_screens_call_the_slot_with_a_captured_screen_name(): void
    {
        foreach ([
            'app/Admin/Controllers/UserController.php' => '$this->permission_name',
            'Modules/AgencyApp/Http/Controllers/Admin/FreeUserController.php' => '$permission',
            'Modules/Family/Http/Controllers/web/UserFamilyController.php' => '$permission',
        ] as $file => $screen) {
            $this->assertStringContainsString('UserGridColumns::apply($grid, ' . $screen . ', Admin::user());', file_get_contents(base_path($file)), $file);
        }
    }

    /** #252: $after puts the column where the screen calls applyAfter() for that key, once, instead of at the end */
    public function test_a_column_with_after_is_drawn_right_after_that_base_column_and_only_once(): void
    {
        UserGridColumns::register('qa-after', 'qa', 'After', fn () => 'x', null, null, 20, null, 'name');
        UserGridColumns::register('qa-plain', 'qa', 'Plain', fn () => 'x', null, null, 10);
        $g = $this->grid();
        $g->column('id', 'id');
        $g->column('name', 'name');
        UserGridColumns::applyAfter($g, 'users', $this->admin([]), 'name');
        $g->column('base-tail', 'tail');
        UserGridColumns::apply($g, 'users', $this->admin([]));

        $this->assertSame(['id', 'name', 'qa-after', 'base-tail', 'qa-plain'], $this->keys($g));
    }

    public function test_a_column_with_after_still_lands_at_the_end_when_the_screen_never_draws_that_anchor(): void
    {
        UserGridColumns::register('qa-after', 'qa', 'After', fn () => 'x', null, null, 20, null, 'name');
        UserGridColumns::register('qa-plain', 'qa', 'Plain', fn () => 'x', null, null, 10);
        $g = $this->grid();
        $g->column('name', 'name');
        UserGridColumns::apply($g, 'users', $this->admin([]));

        $this->assertSame(['name', 'qa-plain', 'qa-after'], $this->keys($g), 'by order, nothing lost');
    }

    public function test_a_column_without_after_does_not_move_and_applyAfter_draws_nothing_for_it(): void
    {
        UserGridColumns::register('qa-plain', 'qa', 'Plain', fn () => 'x', null, null, 10);
        $g = $this->grid();
        $g->column('name', 'name');
        UserGridColumns::applyAfter($g, 'users', $this->admin([]), 'name');
        $this->assertSame(['name'], $this->keys($g));
        UserGridColumns::apply($g, 'users', $this->admin([]));
        $this->assertSame(['name', 'qa-plain'], $this->keys($g));
    }

    public function test_the_screen_filter_and_the_capability_still_apply_to_a_column_with_after(): void
    {
        UserGridColumns::register('qa-after', 'qa', 'After', fn () => 'x', ['qa-cap'], ['users'], 20, null, 'name');
        $g = $this->grid();
        $g->column('name', 'name');
        UserGridColumns::applyAfter($g, 'free-users', $this->admin(['qa-cap']), 'name');
        UserGridColumns::applyAfter($g, 'users', $this->admin([]), 'name');
        UserGridColumns::apply($g, 'users', $this->admin([]));
        $this->assertSame(['name'], $this->keys($g), 'wrong screen, then no capability: no column, not even at the end');

        $g2 = $this->grid();
        $g2->column('name', 'name');
        UserGridColumns::applyAfter($g2, 'users', $this->admin(['qa-cap']), 'name');
        $this->assertSame(['name', 'qa-after'], $this->keys($g2));
    }
}
