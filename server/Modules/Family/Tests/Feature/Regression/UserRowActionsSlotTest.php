<?php

namespace Modules\Family\Tests\Feature\Regression;

use Modules\Family\Tests\Support\BaseFactoryColumns;
use Tests\Feature\Regression\RegressionTestCase;

use App\Admin\Support\UserRowActions;
use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Actions\RowAction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A feature adds a button to a row of the panel's user lists through UserRowActions, and the screens draw it without
 * naming the feature. The button is a view of the action: it needs the screen capability, the row condition, and is
 * never built when it is not shown.
 */
class UserRowActionsSlotTest extends RegressionTestCase
{
    use BaseFactoryColumns;
    protected function setUp(): void
    {
        parent::setUp();
        UserRowActions::flush();
    }

    protected function tearDown(): void
    {
        UserRowActions::flush();
        parent::tearDown();
    }

    private function button(string $name): RowAction
    {
        return new class($name) extends RowAction {
            public $name;

            public function __construct(string $n)
            {
                $this->name = $n;
                parent::__construct();
            }

            public function render()
            {
                return '<a class="qa-row-btn">' . e($this->name) . '</a>';
            }
        };
    }

    /** the row-actions collector the grid hands to the callback */
    private function collector(): object
    {
        return new class {
            public array $added = [];

            public function add($a): void
            {
                $this->added[] = $a;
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

    private function names(object $collector): array
    {
        return array_map(fn ($a) => $a->name, $collector->added);
    }

    public function test_a_registered_button_is_added_with_the_screen_capability_and_the_row_condition(): void
    {
        $built = 0;
        UserRowActions::register('qa-kick', 'qa', function ($row, Request $r) use (&$built) {
            $built++;

            return $this->button('kick ' . $row->id);
        }, 'qa-kick-switch', 50, fn ($row) => $row->agency_id >= 1);

        $c = $this->collector();
        UserRowActions::apply($c, (object) ['id' => 1, 'agency_id' => 3], 'users', $this->admin(['qa-kick-switch-users']));
        $this->assertSame(['kick 1'], $this->names($c));

        $c = $this->collector();
        UserRowActions::apply($c, (object) ['id' => 2, 'agency_id' => 0], 'users', $this->admin(['qa-kick-switch-users']));
        $this->assertSame([], $this->names($c), 'a row that does not match the condition gets no button');
        $this->assertSame(1, $built, 'and the button is not even built for it');
    }

    public function test_a_button_without_the_capability_is_not_drawn_and_not_built(): void
    {
        $built = 0;
        UserRowActions::register('qa-kick', 'qa', function () use (&$built) {
            $built++;

            return $this->button('kick');
        }, 'qa-kick-switch');
        $row = (object) ['id' => 1, 'agency_id' => 1];

        foreach ([
            $this->admin([]),
            $this->admin(['qa-kick-switch-free-users']),   // the capability of ANOTHER screen
            $this->admin(['qa-kick-switch']),               // the bare prefix is not a capability
            null,                                           // no panel user at all
        ] as $who) {
            $c = $this->collector();
            UserRowActions::apply($c, $row, 'users', $who);
            $this->assertSame([], $c->added);
        }
        $this->assertSame(0, $built);

        $c = $this->collector();
        UserRowActions::apply($c, $row, 'users', $this->admin(['*']));
        $this->assertSame(1, $built, "'*' sees it");
        $this->assertCount(1, $c->added);
    }

    public function test_base_keys_stay_the_bases_and_the_order_is_by_order_then_key(): void
    {
        UserRowActions::register('ban-user', 'qa', fn () => $this->button('shadow'));
        UserRowActions::register('qa-b', 'qa', fn () => $this->button('b'), null, 10);
        UserRowActions::register('qa-a', 'qa', fn () => $this->button('a'), null, 90);
        UserRowActions::register('qa-c', 'qa', fn () => $this->button('c'), null, 10);

        $c = $this->collector();
        UserRowActions::apply($c, (object) ['id' => 1], 'users', $this->admin([]));
        $this->assertSame(['b', 'c', 'a'], $this->names($c), 'a base key is ignored; the rest is by order then key');
    }

    public function test_a_make_that_returns_null_adds_nothing(): void
    {
        UserRowActions::register('qa-none', 'qa', fn () => null);
        $c = $this->collector();
        UserRowActions::apply($c, (object) ['id' => 1], 'users', $this->admin([]));
        $this->assertSame([], $c->added);
    }

    public function test_registration_rules(): void
    {
        UserRowActions::register('qa-x', 'qa', fn () => null);
        UserRowActions::register('qa-x', 'qa', fn () => null);
        $this->assertSame(['qa-x' => 'qa'], UserRowActions::registered(), 'the same owner again replaces quietly');

        try {
            UserRowActions::register('qa-x', 'other', fn () => null);
            $this->fail('another owner took a registered key');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(\InvalidArgumentException::class);
        UserRowActions::register('Bad Key', 'qa', fn () => null);
    }

    private function adminWith(array $permissionSlugs): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-ra-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-RA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-ra-role-' . uniqid(), ['name' => 'QA RA Role']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissionSlugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }


    /** users-family: same slot, same trap (the callback is bound to Encore's displayer); a row needs a family and an active family_user */
    public function test_the_family_users_list_keeps_its_rows_and_draws_the_registered_button_with_the_screens_capability(): void
    {
        UserRowActions::register('qa-probe', 'qa', fn ($row) => $this->button('QA-PROBE-BTN'), 'qa-probe-switch', 50);
        $family = \Modules\Family\Database\Factories\FamilyFactory::new()->create();
        $member = $this->makeUser(['name' => 'QaRowProbeXyz', 'family_id' => $family->id]);
        \Modules\Family\Database\Factories\FamilyUserFactory::new()->create(['user_id' => $member->id, 'family_id' => $family->id, 'status' => 1]);

        $this->actingAs($this->adminWith(['browse-users-family', 'show-users-family', 'edit-users-family']), 'admin');
        $html = $this->get('/admin/family-users')->assertOk()->getContent();
        $this->assertStringContainsString('QaRowProbeXyz', $html, 'the row is still on the page');
        $this->assertStringNotContainsString('QA-PROBE-BTN', $html);
        $this->assertStringNotContainsString('Undefined property', $html);

        $this->actingAs($this->adminWith(['browse-users-family', 'show-users-family', 'edit-users-family', 'qa-probe-switch-users-family']), 'admin');
        $html = $this->get('/admin/family-users')->assertOk()->getContent();
        $this->assertStringContainsString('QaRowProbeXyz', $html);
        $this->assertStringContainsString('QA-PROBE-BTN', $html);
    }

    /** the admin users list draws a registered button, only for an admin with ITS screen's capability */
    public function test_the_users_list_draws_the_registered_button_only_for_an_admin_with_the_screens_capability(): void
    {
        UserRowActions::register('qa-probe', 'qa', fn ($row) => $this->button('QA-PROBE-BTN'), 'qa-probe-switch', 50);
        $this->makeUser(['name' => 'QaRowProbeXyz']);

        $this->actingAs($this->adminWith(['browse-users', 'show-users', 'edit-users']), 'admin');
        $html = $this->get('/admin/users')->assertOk()->getContent();
        $this->assertStringContainsString('QaRowProbeXyz', $html, 'the probe row is on the page');
        $this->assertStringNotContainsString('QA-PROBE-BTN', $html, 'without the capability the button is not drawn');

        $this->actingAs($this->adminWith(['browse-users', 'show-users', 'edit-users', 'qa-probe-switch-users']), 'admin');
        $this->assertStringContainsString('QA-PROBE-BTN', $this->get('/admin/users')->assertOk()->getContent());

        $this->actingAs($this->adminWith(['browse-users', 'show-users', 'edit-users', 'qa-probe-switch-free-users']), 'admin');
        $this->assertStringNotContainsString('QA-PROBE-BTN', $this->get('/admin/users')->assertOk()->getContent(), "another screen's capability does not open this screen");
    }

    /** the first consumer: the invitation feature draws its own button on the users list */
    #[\PHPUnit\Framework\Attributes\Group('needs:Invitation')]
    public function test_the_invite_button_comes_from_the_invitation_feature_and_only_with_the_screens_capability(): void
    {
        $this->assertNotContains('invite-switch', UserRowActions::BASE_KEYS);
        $this->assertStringNotContainsString('InviteSwitchAction', file_get_contents(base_path('app/Admin/Controllers/UserController.php')), 'the base list names no invitation class');
        (new \Modules\Invitation\Providers\InvitationServiceProvider($this->app))->boot();
        // a plain probe button on every row = the number of rows the page shows, on any database (an empty one or one with hundreds of users)
        UserRowActions::register('qa-count', 'qa', fn ($row) => $this->button('QA-ROW-MARK'));
        $this->assertSame('invitation', UserRowActions::registered()['invite-switch'] ?? null);
        foreach (range(1, 25) as $i) {
            $this->makeUser();   // more rows than one page (20), like a real database
        }
        $this->makeUser(['name' => 'QaRowProbeXyz']);

        $this->actingAs($this->adminWith(['browse-users', 'show-users', 'edit-users']), 'admin');
        $this->assertStringNotContainsString('Show Invite Code', $this->get('/admin/users')->assertOk()->getContent(), 'without the capability, no row has it');

        $this->actingAs($this->adminWith(['browse-users', 'show-users', 'edit-users', 'invite-switch-users']), 'admin');
        $html = $this->get('/admin/users')->assertOk()->getContent();
        $rows = substr_count($html, 'QA-ROW-MARK');
        $this->assertGreaterThanOrEqual(1, $rows);
        $this->assertSame($rows, substr_count($html, 'Show Invite Code'), 'one invite button per row, from the invitation feature, not twice (the base no longer draws it)');
    }

    /** $screens: where the product shows the button; a screen outside the list never draws it, not even for '*' */
    public function test_a_screen_list_limits_where_the_button_is_drawn_and_null_means_everywhere(): void
    {
        UserRowActions::register('qa-users-only', 'qa', fn () => $this->button('only-users'), null, 10, null, ['users']);
        UserRowActions::register('qa-everywhere', 'qa', fn () => $this->button('everywhere'), null, 20, null, null);
        $row = (object) ['id' => 1];

        foreach (['users' => ['only-users', 'everywhere'], 'free-users' => ['everywhere'], 'users-family' => ['everywhere']] as $screen => $expected) {
            foreach ([$this->admin(['*']), $this->admin([])] as $who) {
                $c = $this->collector();
                UserRowActions::apply($c, $row, $screen, $who);
                $this->assertSame($expected, $this->names($c), "screen {$screen}");
            }
        }

        $this->expectException(\InvalidArgumentException::class);
        UserRowActions::register('qa-nowhere', 'qa', fn () => null, null, 100, null, []);
    }


    /** free-users and users-family need real fixtures to list a row (the free list and the family list filter their rows); the wiring of the three screens is pinned in the source */
    #[\PHPUnit\Framework\Attributes\Group('needs:AgencyApp')]
    public function test_all_three_user_screens_call_the_slot_after_their_own_buttons(): void
    {
        foreach ([
            'app/Admin/Controllers/UserController.php' => '$permission',
            'Modules/AgencyApp/Http/Controllers/Admin/FreeUserController.php' => '$permission',
            'Modules/Family/Http/Controllers/web/UserFamilyController.php' => '$permission',
        ] as $file => $screen) {
            $src = file_get_contents(base_path($file));
            $this->assertStringContainsString('UserRowActions::apply($actions, $model, ' . $screen . ', Admin::user());', $src, $file);
            $this->assertStringNotContainsString('UserRowActions::apply($actions, $model, $this->', $src, "{$file}: \$this is the row-actions displayer inside Encore's callback");
        }
    }
}
