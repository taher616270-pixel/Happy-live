<?php

namespace Modules\Gifts\Tests\Feature\Rbac;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * backend issue #131.
 *
 * /admin/_handle_action_ and /preview/admin/_handle_action_ ran the vendor
 * executor: `_action`, `_model` and `_key` straight from the request. Encore's
 * generic Delete deletes whatever row they name, with no permission check, and
 * most custom actions carry no authorize() - so any signed-in staff account,
 * whatever it holds, and any preview account, could delete an admin, an app user
 * or a role, or run any action on any row.
 *
 * Every request sends X-Requested-With: a laravel-admin denial otherwise exit()s
 * and kills the PHPUnit process.
 */
class AdminHandleActionAllowListTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL admin schema, but the test DB is not MySQL.');
        }

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_user_permissions', 'users', 'delete_accounts'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->fail("required table {$table} is missing in the test DB: migrate it (DB_DATABASE=<db> APP_ENV=testing php artisan migrate --force).");
            }
        }

        Cache::flush();
    }

    private function admin(array $attributes = []): Admin
    {
        $id = DB::table('admin_users')->insertGetId(array_merge([
            'email'   => 'i131_' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'issue 131',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));

        return Admin::findOrFail($id);
    }

    private function grant(Admin $admin, string ...$slugs): Admin
    {
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now(),
                ]);

            DB::table('admin_user_permissions')->insert([
                'user_id' => $admin->id, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Admin::flushAllCachedPermissions();

        return $admin;
    }

    /** A staff account holding one ordinary write permission: past the view-only gate, nothing more. */
    private function employee(): Admin
    {
        return $this->grant($this->admin(), 'edit-gift');
    }

    private function platformAdmin(array $attributes = []): Admin
    {
        $admin = $this->admin($attributes);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $admin;
    }

    private function appUser(array $attributes = []): int
    {
        return (int) DB::table('users')->insertGetId(array_merge([
            'name' => 'i131-u-' . uniqid(), 'uid' => random_int(10000000, 99999999),
            'is_super_admin' => 0, 'created_at' => now(), 'updated_at' => now(),
        ], $attributes));
    }

    private function deleteAccountRow(): int
    {
        return (int) DB::table('delete_accounts')->insertGetId(['title' => 'qa reason', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function send(Admin $actor, array $data, string $url = '/admin/_handle_action_')
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post($url, $data);
    }

    private function genericDelete(string $modelClass, int $key): array
    {
        return [
            '_action' => 'Encore_Admin_Grid_Actions_Delete',
            '_model'  => str_replace('\\', '_', $modelClass),
            '_key'    => $key,
        ];
    }

    // ------------------------------------------------------------ generic Delete

    public function test_an_employee_cannot_delete_a_platform_admin_through_the_generic_delete(): void
    {
        $victim = $this->platformAdmin();

        $this->send($this->employee(), $this->genericDelete(Admin::class, $victim->id))->assertForbidden();

        $this->assertTrue(DB::table('admin_users')->where('id', $victim->id)->whereNull('deleted_at')->exists());
    }

    public function test_an_employee_cannot_delete_an_app_user_through_the_generic_delete(): void
    {
        $userId = $this->appUser();

        $this->send($this->employee(), $this->genericDelete(\App\Models\User::class, $userId))->assertForbidden();

        $this->assertTrue(DB::table('users')->where('id', $userId)->whereNull('deleted_at')->exists());
    }

    public function test_an_employee_cannot_delete_a_role_through_the_generic_delete(): void
    {
        $roleId = $this->adminRoleId('i131-role-' . uniqid(), ['name' => 'I131']);

        $this->send($this->employee(), $this->genericDelete(config('admin.database.roles_model'), $roleId))->assertForbidden();

        $this->assertTrue(DB::table('admin_roles')->where('id', $roleId)->exists());
    }

    public function test_the_generic_delete_needs_the_delete_permission_of_a_screen_built_on_that_model(): void
    {
        $withoutPermission = $this->deleteAccountRow();
        $this->send($this->employee(), $this->genericDelete(\App\Models\DeleteAccount::class, $withoutPermission))->assertForbidden();
        $this->assertTrue(DB::table('delete_accounts')->where('id', $withoutPermission)->exists());

        $withPermission = $this->deleteAccountRow();
        $this->send($this->grant($this->admin(), 'delete-delete-account-details'), $this->genericDelete(\App\Models\DeleteAccount::class, $withPermission))->assertOk();
        $this->assertFalse(DB::table('delete_accounts')->where('id', $withPermission)->exists(), 'The screen\'s own delete permission still deletes.');
    }

    public function test_the_generic_delete_needs_the_owning_screen_not_any_screen_listing_the_model(): void
    {
        $carouselId = fn () => (int) DB::table('home_carousels')->insertGetId(['img' => 'i131.png', 'type' => 0, 'created_at' => now(), 'updated_at' => now()]);

        // country-banners lists HomeCarousel too; the banner screen owns it.
        $row = $carouselId();
        $this->send($this->grant($this->admin(), 'delete-country-banners'), $this->genericDelete(\Modules\Banners\Entities\HomeCarousel::class, $row))->assertForbidden();
        $this->assertTrue(DB::table('home_carousels')->where('id', $row)->exists());

        $row = $carouselId();
        $this->send($this->grant($this->admin(), 'delete-banner'), $this->genericDelete(\Modules\Banners\Entities\HomeCarousel::class, $row))->assertOk();
        $this->assertFalse(DB::table('home_carousels')->where('id', $row)->exists());
    }

    public function test_a_model_split_by_a_column_needs_the_owner_of_the_row_the_key_resolves_to(): void
    {
        $coin = fn (string $packageType) => (int) DB::table('payment_coins')->insertGetId([
            'title' => 'i131', 'package_type' => $packageType, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $shipping = $coin('shipping_agency');
        $plain = $coin('user');
        $actor = $this->grant($this->admin(), 'delete-payment-coin');

        $this->send($actor, $this->genericDelete(\Modules\PaymentGateways\Entities\PaymentCoin::class, $shipping))->assertForbidden();
        // A comma list resolves to its first id, in the guard as in the vendor.
        $this->send($actor, [
            '_action' => 'Encore_Admin_Grid_Actions_Delete', '_model' => 'App_Models_PaymentCoin', '_key' => $shipping . ',' . $plain,
        ])->assertForbidden();
        $this->assertSame(2, DB::table('payment_coins')->whereIn('id', [$plain, $shipping])->count(), 'a row of the shipping-agency screen was deleted');

        $this->send($actor, $this->genericDelete(\Modules\PaymentGateways\Entities\PaymentCoin::class, $plain))->assertOk();
        $this->assertFalse(DB::table('payment_coins')->where('id', $plain)->exists());
    }

    public function test_a_split_model_row_needs_a_screen_whose_grid_lists_it(): void
    {
        $gift = fn (?int $type) => (int) DB::table('gifts')->insertGetId(['type' => $type, 'enable' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $giftScreen = $this->grant($this->admin(), 'delete-gift');

        // GiftController::grid() hides type 8 (and NULL, as SQL `!=` does); no grid lists them.
        foreach ([8, null] as $type) {
            $row = $gift($type);
            $this->send($giftScreen, $this->genericDelete(\Modules\Gifts\Entities\Gift::class, $row))->assertForbidden();
            $this->assertTrue(DB::table('gifts')->where('id', $row)->exists(), 'a gift no grid lists was deleted');
        }

        // Type 7 is listed by the gift screen.
        $row = $gift(7);
        $this->send($giftScreen, $this->genericDelete(\Modules\Gifts\Entities\Gift::class, $row))->assertOk();
        $this->assertFalse(DB::table('gifts')->where('id', $row)->exists());

        $ware = (int) DB::table('wares')->insertGetId(['type' => 4, 'get_type' => null, 'created_at' => now(), 'updated_at' => now()]);
        $this->send($this->grant($this->admin(), 'delete-wares', 'delete-store'), $this->genericDelete(\Modules\Mall\Models\Ware::class, $ware))->assertForbidden();
        $this->assertTrue(DB::table('wares')->where('id', $ware)->exists(), 'a ware with get_type NULL is on no grid');
    }

    public function test_the_batch_delete_tool_is_not_an_executor_action(): void
    {
        $row = $this->deleteAccountRow();

        $this->send($this->platformAdmin(), [
            '_action' => 'Encore_Admin_Grid_Tools_BatchDelete', '_model' => 'App_Models_DeleteAccount', '_key' => (string) $row,
        ])->assertForbidden();

        $this->assertTrue(DB::table('delete_accounts')->where('id', $row)->exists());
    }

    // ------------------------------------------------------------ tenant accounts

    public function test_a_tenant_account_gets_no_generic_delete(): void
    {
        $row = $this->deleteAccountRow();

        foreach (['country', 'sub_country', 'region', 'sub_region', 'bd', 'shipping_super_admin'] as $type) {
            $tenant = $this->grant($this->admin(['type' => $type]), 'delete-delete-account-details');

            $this->assertNotNull(
                \App\Admin\Support\HandleActionPolicy::refusal($tenant, \Encore\Admin\Grid\Actions\Delete::class, \App\Models\DeleteAccount::class, fn () => \App\Models\DeleteAccount::findOrFail($row)),
                "{$type}: the policy allowed a generic delete"
            );
            $this->assertNotSame(200, $this->send($tenant, $this->genericDelete(\App\Models\DeleteAccount::class, $row))->status(), "{$type} reached the executor");
        }

        $this->assertTrue(DB::table('delete_accounts')->where('id', $row)->exists());
    }

    // ------------------------------------------------------------ selectable / renderable / form

    private function fetch(Admin $actor, string $url)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($url);
    }

    public function test_a_selectable_no_screen_renders_is_refused_even_for_a_platform_admin(): void
    {
        foreach ([$this->employee(), $this->platformAdmin()] as $actor) {
            $this->fetch($actor, '/admin/_handle_selectable_?selectable=App_Selectables_NoScreenRendersThis')->assertForbidden();
        }
    }

    public function test_a_selectable_needs_the_create_or_edit_permission_of_a_screen_rendering_it(): void
    {
        $url = '/admin/_handle_selectable_?selectable=App_Selectables_AllUsers';

        $this->fetch($this->employee(), $url)->assertForbidden();
        $this->fetch($this->grant($this->admin(), 'create-official-messages'), $url)->assertOk();
    }

    public function test_a_selectable_cannot_be_given_the_attribute_it_prints_as_the_row_key(): void
    {
        $hash = bcrypt('i131-selectable-key');
        $this->admin(['type' => 'country', 'password' => $hash]);
        $admin = $this->platformAdmin();
        $url = '/admin/_handle_selectable_?selectable=Modules_AdminPositions_Selectables_CountryAccounts';

        foreach (['&args[0]=0&args[1]=password', '&args[0]=0&args[key]=password', '&args[0][]=1'] as $args) {
            $response = $this->fetch($admin, $url . $args);
            $response->assertForbidden();
            $this->assertStringNotContainsString($hash, (string) $response->getContent());
        }

        // What BelongsTo / BelongsToRelation send.
        foreach (['', '&args[0]=0', '&args[0]=1'] as $args) {
            $response = $this->fetch($admin, $url . $args);
            $response->assertOk();
            $this->assertStringNotContainsString($hash, (string) $response->getContent());
        }
    }

    public function test_a_selectable_named_in_the_body_of_the_get_is_refused(): void
    {
        $this->app['auth']->forgetGuards();

        $this->actingAs($this->grant($this->admin(), 'create-official-messages'), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->json('GET', '/admin/_handle_selectable_?selectable=App_Selectables_AllUsers', ['selectable' => 'Modules_AdminPositions_Selectables_CountryAccounts'])
            ->assertForbidden();
    }

    public function test_renderable_and_widget_form_executors_run_nothing_no_screen_renders(): void
    {
        $admin = $this->platformAdmin();

        $this->fetch($admin, '/admin/_handle_renderable_?renderable=App_Admin_Extensions_Modals_ChargeModal')->assertForbidden();

        // a widget form no screen renders (the one this used to name, ProfileForm, was removed as dead): a real Form class that is in no screen's list
        $this->assertArrayNotHasKey(\Encore\Admin\Widgets\Form::class, \App\Admin\Support\HandleActionPolicy::forms());
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_form_', ['_form_' => \Encore\Admin\Widgets\Form::class])
            ->assertForbidden();
    }

    // ------------------------------------------------------------ custom actions

    public function test_an_employee_cannot_run_a_custom_action_its_permissions_do_not_show_it(): void
    {
        $agencyId = (int) DB::table('agencies')->insertGetId(['name' => 'I131-' . uniqid(), 'type' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $userId = $this->appUser(['agency_id' => $agencyId]);

        $this->send($this->employee(), [
            '_action' => 'Modules_AgencyApp_Actions_KickOfAgencyAction', '_model' => 'App_Models_User', '_key' => $userId,
        ])->assertForbidden();

        $this->assertSame($agencyId, (int) DB::table('users')->where('id', $userId)->value('agency_id'));
    }

    public function test_an_action_is_refused_on_a_model_its_grids_are_not_built_on(): void
    {
        $victim = $this->platformAdmin();
        $actor = $this->grant($this->admin(), 'kick-agency-switch-users');

        $this->send($actor, [
            '_action' => 'Modules_AgencyApp_Actions_KickOfAgencyAction', '_model' => 'App_Models_Admin', '_key' => $victim->id,
        ])->assertForbidden();
    }

    public function test_an_action_no_screen_renders_is_refused_even_for_a_platform_admin(): void
    {
        $this->send($this->platformAdmin(), [
            '_action' => 'App_Admin_Actions_NoScreenRendersThisAction', '_model' => 'App_Models_Admin', '_key' => 1,
        ])->assertForbidden();
    }

    // ------------------------------------------------------------ guard: the lists follow the code

    /** @return array<string, string> path => source, for the trees whose screens post to this executor */
    private function panelSources(): array
    {
        $sources = [];
        foreach (['app', 'Modules', 'resources/views'] as $dir) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir)));
            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', (string) $file);
                // a feature's tests sit under Modules/<X>/Tests now: they are not panel code and their fixtures write class names in strings
                if (! str_ends_with($path, '.php')
                    || str_contains($path, '/Tests/')
                    || str_contains($path, '/Modules/AdminPositions/Country/Http/Controllers/Portal/')
                    || str_contains($path, '/app/Admin/Support/HandleActionPolicy.php')) {
                    continue;
                }
                // A provider that REGISTERS the lists names the classes inside HandleActionRegistry::register(...), it does not
                // render them: only that call is cut out, so a provider that registers AND draws is still scanned for the rest.
                $source = $this->withoutRegisterCalls(file_get_contents($path));
                // Commented-out code renders nothing.
                $source = preg_replace('~^\s*(//|\*|#).*$~m', '', $source);
                // The gifts are reached through the base's Rows accessors (the base never names a gift class): a grid built on
                // Rows::giftModel() is a grid on the gift model, and Rows::giftSelectable() is the gift picker.
                $sources[$path] = str_replace(
                    ['new (\\Modules\\Gifts\\Support\\Gifts\\Rows::giftModel())', '\\Modules\\Gifts\\Support\\Gifts\\Rows::giftSelectable()'],
                    ['new \\Modules\\Gifts\\Entities\\Gift', '\\Modules\\Gifts\\Selectables\\Gifts::class'],
                    $source
                );
            }
        }

        return $sources;
    }

    /**
     * The registries a provider fills with Selectables (they are pickers a feature OFFERS, not screens): the allow list itself, the official
     * message audiences, the reward pickers.
     *
     * @var list<string>
     */
    private const REGISTER_CALLS = ['HandleActionRegistry::register(', 'OfficialMessageAudiences::register(', '$pickers->register(', 'RewardPickers::class)->register('];

    /** The source with every register call of REGISTER_CALLS ( ... ) (balanced parentheses, quoted strings skipped) removed. */
    private function withoutRegisterCalls(string $source): string
    {
        foreach (self::REGISTER_CALLS as $needle) {
            $source = $this->withoutCallsOf($source, $needle);
        }

        return $source;
    }

    private function withoutCallsOf(string $source, string $needle): string
    {
        while (($start = strpos($source, $needle)) !== false) {
            $i = $start + strlen($needle);
            $depth = 1;
            $len = strlen($source);
            while ($i < $len && $depth > 0) {
                $c = $source[$i];
                if ($c === "'" || $c === '"') {
                    for ($i++; $i < $len && $source[$i] !== $c; $i++) {
                        if ($source[$i] === '\\') {
                            $i++;
                        }
                    }
                } elseif ($c === '(') {
                    $depth++;
                } elseif ($c === ')') {
                    $depth--;
                }
                $i++;
            }
            $source = substr($source, 0, $start) . substr($source, $i);
        }

        return $source;
    }

    private function resolveClass(string $name, string $source): ?string
    {
        if (str_starts_with($name, '\\')) {
            return ltrim($name, '\\');
        }
        $namespace = preg_match('/^namespace\s+([\w\\\\]+);/m', $source, $n) ? $n[1] : '';
        $first = explode('\\', $name)[0];
        if (preg_match('/^use\s+([\w\\\\]*\\\\' . preg_quote($first, '/') . ');/m', $source, $u)) {
            return $u[1] . substr($name, strlen($first));
        }
        if (preg_match('/^use\s+([\w\\\\]+)\s+as\s+' . preg_quote($first, '/') . ';/m', $source, $u)) {
            return $u[1] . substr($name, strlen($first));
        }

        return $namespace !== '' ? $namespace . '\\' . $name : $name;
    }

    /** Autoloading arbitrary vendor names (scaffold helpers) fatals on PHP 8; every action and grid model here lives in App or Modules. */
    private function isAppClass(?string $class): bool
    {
        return $class !== null && (str_starts_with($class, 'App\\') || str_starts_with($class, 'Modules\\'));
    }

    public function test_every_action_a_screen_renders_is_in_the_allow_list(): void
    {
        $missing = [];

        foreach ($this->panelSources() as $path => $source) {
            preg_match_all('/new\s+(\\\\?[A-Z][\w\\\\]*)\s*\(/', $this->withoutHandlerCalls($source), $matches);
            foreach (array_unique($matches[1]) as $name) {
                $class = $this->resolveClass($name, $source);
                if (! $this->isAppClass($class) || ! class_exists($class) || ! is_subclass_of($class, \Encore\Admin\Actions\Action::class)) {
                    continue;
                }
                if ($this->isDeferredAndNotInstalled(substr($path, strlen(str_replace('\\', '/', base_path())) + 1))) {
                    continue;
                }
                if (! array_key_exists($class, \App\Admin\Support\HandleActionPolicy::actions())) {
                    $missing[$class][] = $path;
                }
            }
        }

        $this->assertSame([], $missing, 'A screen renders an action HandleActionPolicy::actions() does not list: add it with its grid model(s) and the permission the screen shows it for.');
    }

    /** An action built only to call its handler, `(new SomeAction())->handle(...)` (a feature call runs it for another feature), renders nothing. */
    private function withoutHandlerCalls(string $source): string
    {
        return preg_replace('/\(\s*new\s+\\\\?[A-Z][\w\\\\]*\s*\([^()]*\)\s*\)\s*->\s*handle\s*\(/', '(', $source);
    }

    public function test_an_action_built_only_to_call_its_handler_is_not_a_screen_that_renders_it(): void
    {
        $source = "<?php\n"
            . "\App\Support\FeatureCalls::register('vip.dedicate_level', 'vip', fn (\$m) => (new \Modules\Vip\Admin\Actions\DedicateVipLevelAction())->handle(\$m));\n"
            . "\$grid->actions(fn (\$a) => \$a->add(new \Modules\Vip\Admin\Actions\DeleteUserVipAction()));   // an action a screen really renders\n";

        $kept = $this->callPrivate('withoutHandlerCalls', $source);

        $this->assertStringNotContainsString('DedicateVipLevelAction', $kept, 'only its handler runs: no screen renders the action');
        $this->assertStringContainsString('new \Modules\Vip\Admin\Actions\DeleteUserVipAction()', $kept, 'an action a screen builds and adds is still scanned, so a missing permission is still caught');
    }

    public function test_every_allow_list_entry_is_consistent_with_its_class(): void
    {
        foreach (\App\Admin\Support\HandleActionPolicy::actions() as $class => $entry) {
            $this->assertTrue(class_exists($class), "{$class} does not exist.");
            $isGrid = is_subclass_of($class, \Encore\Admin\Actions\GridAction::class);
            $this->assertSame($isGrid, $entry['models'] !== null, "{$class}: grid actions name their grid model(s), other actions name none.");

            if ($entry['permissions'] === null) {
                $method = new \ReflectionMethod($class, 'authorize');
                $this->assertSame($class, $method->getDeclaringClass()->getName(), "{$class} has no permission in the list, so it must enforce its own authorize().");
            }
        }
    }

    /**
     * A grid model of a feature that is not installed in this composition has no owner in the delete lists: its provider is not booted, so it
     * registers nothing. The model is judged when its feature is installed (then its provider registers the owner, or this test names the gap).
     */
    /**
     * Features the owner put aside (owner 11-20: "the deferred features, leave them"). Their reward screens do not register `reward.screen`
     * and their pickers are not in the allow list yet. A screen of one of them is not judged HERE while the feature is not installed; the
     * moment the feature is installed the exception stops applying and its screens are judged like any other (its owner registers them).
     */
    private const DEFERRED_FEATURES = [
        'RoleRewards' => 'owner 11-20: the deferred features are left alone',
        'Milestones' => 'owner 11-20: the deferred features are left alone',
        'HostLevel' => 'owner 11-20: the deferred features are left alone',
        'EventPk' => 'owner 11-20: the deferred features are left alone',
    ];

    /** A source of a deferred feature that is not installed in this composition (judged again when the feature is installed). */
    private function isDeferredAndNotInstalled(string $relativePath): bool
    {
        // Any feature that is not installed here (a closed switch, e.g. Emoji or RoomBoom) booted no provider, so none of its screens' entries are
        // registered: its sources are judged when it is installed. DEFERRED_FEATURES only documents the ones the owner put aside on purpose.
        if (! preg_match('#^Modules/(\w+)/#', $relativePath, $m)) {
            return false;
        }

        return $this->notInstalled($m[1]);
    }

    /** @var array<string, true> the features this test did not judge because they are not installed (named in the output of the run) */
    private array $notJudged = [];

    private function notInstalled(string $module): bool
    {
        if (\Nwidart\Modules\Facades\Module::has($module) && \Nwidart\Modules\Facades\Module::isEnabled($module)) {
            return false;
        }
        $this->notJudged[$module] = true;

        return true;
    }

    protected function tearDown(): void
    {
        if ($this->notJudged !== []) {
            $names = array_keys($this->notJudged);
            sort($names);
            fwrite(STDERR, PHP_EOL . '[' . $this->name() . '] NOT JUDGED, feature not installed in these statuses: ' . implode(', ', $names) . PHP_EOL);
        }

        parent::tearDown();
    }

    private function belongsToAFeatureThatIsNotInstalled(string $model): bool
    {
        if (! preg_match('/^Modules\\\\(\w+)\\\\/', $model, $m)) {
            return false;
        }

        return $this->notInstalled($m[1]);
    }

    public function test_every_grid_model_has_an_owning_screen_for_the_generic_delete(): void
    {
        $screens = [];

        foreach ($this->panelSources() as $path => $source) {
            if (! preg_match_all('/new\s+Grid\s*\(\s*new\s+(\\\\?[A-Z][\w\\\\]*)/', $source, $grids)
                || ! preg_match("/permission_name\s*=\s*['\"]([^'\"]+)['\"]/", $source, $permission)) {
                continue;
            }
            foreach (array_unique($grids[1]) as $name) {
                $model = $this->resolveClass($name, $source);
                if ($this->isAppClass($model) && class_exists($model) && ! in_array($model, \App\Admin\Support\HandleActionPolicy::platformOnlyModels(), true)) {
                    $screens[$model][] = $permission[1];
                }
            }
        }

        $problems = [];
        foreach ($screens as $model => $permissionNames) {
            if ($this->belongsToAFeatureThatIsNotInstalled($model)) {
                continue;
            }
            $owner = \App\Admin\Support\HandleActionPolicy::deletePermissions()[$model] ?? null;
            if ($owner === null) {
                $problems[$model] = 'no owning screen; built by ' . implode(', ', array_unique($permissionNames));
                continue;
            }
            $owners = is_string($owner) ? [$owner] : array_keys($owner);
            if (array_diff($owners, $permissionNames) !== []) {
                $problems[$model] = 'owner(s) ' . implode(', ', array_diff($owners, $permissionNames)) . ' build no grid on it';
            }
        }

        $this->assertSame([], $problems, 'HandleActionPolicy::deletePermissions() must name, for every grid model, the screen(s) that own it.');
    }

    /** Screens with no permission_name: the permission their parent screen gates them with, null for platform admins only. */
    private const UNNAMED_SCREENS = [
        // the official message form draws the pickers the features registered for their audiences (OfficialMessageForm places); the screen carries the permission
        'app/Admin/Support/OfficialMessageForm.php' => 'official-messages',
        // the customer service feature carries its own copy of that form; the same official-messages screen draws it
        'Modules/CustomerService/Admin/Support/OfficialMessageForm.php' => 'official-messages',
        'Modules/AgencyApp/Providers/AgencyAppServiceProvider.php' => 'official-messages',
        'Modules/Bd/Providers/BdServiceProvider.php' => 'official-messages',
        'Modules/Family/Providers/FamilyServiceProvider.php' => 'official-messages',
        'Modules/Milestones/Http/Controllers/web/MilestoneRewardController.php' => 'milestone',
        'Modules/Tasks/Http/Controllers/TaskRewardController.php' => null,
        // the reward kinds draw the picker field of the form of the SuperPackage screen: it carries the permission
        'Modules/Badge/Services/BadgeRewardKind.php' => 'super-package-reward',
        // the provider only registers the badge picker (RewardPickers); it draws nothing
        'Modules/Badge/Providers/BadgeServiceProvider.php' => null,
        // the badge kind of Rewards only names its picker (RewardKind::selectable()); the reward forms that open it carry the permissions and the registry scan below finds them
        'Modules/Badge/Services/BadgeKind.php' => null,
        'Modules/Achievement/Support/AchievementPackageRewardKind.php' => 'super-package-reward',
        'Modules/Mall/Services/WareRewardKind.php' => 'super-package-reward',
        'Modules/Vip/Services/VipPackageRewardKind.php' => 'super-package-reward',
        // the gifts' catalogue port only names the picker it offers to the forms that choose gifts; it draws nothing
        'Modules/Gifts/Services/EloquentGiftCatalogue.php' => null,
        // the gift medals' provider only names the gift picker in the subject of its medal kind (a closure the level form asks); it draws nothing, the levels screen does
        'Modules/GiftMedals/Providers/GiftMedalsServiceProvider.php' => null,
        // a reward kind of Rewards only names its picker (RewardKind::selectable()); the reward forms that open it carry the permissions and the registry scan below finds them.
        // The super package screen is not one of them: it asks the package kinds (App\Admin\Support\RewardKinds::addField), which the special ID does not register
        'Modules/SpecialId/Services/SpecialIdRewardKind.php' => null,
        // the store's product kind of Rewards is the same: it names the all-products picker and draws nothing (the row waits for the store to register that kind)
        'Modules/Mall/Services/WareKind.php' => null,
        // the VIP prize kind only names the picker the reward forms open through PrizeKinds::of('vip')->picker(); it draws nothing
        'Modules/Vip/Services/VipPrizeKind.php' => null,
        // the VIP kind of Rewards is the same: it names the level picker (RewardKind::selectable()) and draws nothing; the reward screens that open it are the ones that register the slot reward.screen
        'Modules/Vip/Services/VipKind.php' => null,
    ];

    public function test_every_selectable_a_screen_renders_is_in_the_allow_list_with_that_screen(): void
    {
        $found = [];
        $missing = [];

        foreach ($this->panelSources() as $path => $source) {
            preg_match_all('/(\\\\?[A-Z][\w\\\\]*)::class/', $source, $matches);
            $candidates = array_map(fn ($name) => $this->resolveClass($name, $source), array_unique($matches[1]));
            // a screen asks the items catalogue for its product picker instead of naming the bag's class
            foreach (['PICK_BY_TYPE', 'PICK_ALL'] as $kind) {
                if (str_contains($source, 'WareCatalog::' . $kind)) {
                    $candidates[] = app(\Modules\Mall\Contracts\WareCatalog::class)->picker(constant(\Modules\Mall\Contracts\WareCatalog::class . '::' . $kind));
                }
            }
            foreach (array_unique($candidates) as $class) {
                if (! $this->isAppClass($class) || ! class_exists($class) || ! is_subclass_of($class, \Encore\Admin\Grid\Selectable::class)) {
                    continue;
                }
                $relative = substr($path, strlen(str_replace('\\', '/', base_path())) + 1);
                $permission = match (true) {
                    (bool) preg_match("/permission_name\s*=\s*['\"]([^'\"]+)['\"]/", $source, $p) => $p[1],
                    array_key_exists($relative, self::UNNAMED_SCREENS) => self::UNNAMED_SCREENS[$relative],
                    default => 'unmapped screen',
                };
                if ($permission === null) {
                    continue;
                }
                $found[$class][] = $permission;
                if ($this->isDeferredAndNotInstalled($relative)) {
                    continue;
                }
                if (! in_array($permission, \App\Admin\Support\HandleActionPolicy::selectables()[$class] ?? [], true)) {
                    $missing[$class][] = $permission . ' (' . $relative . ')';
                }
            }
        }

        // The pickers a feature REGISTERS (RewardPickers, or a reward kind of Rewards) are drawn by the screen that asks the registry for all of
        // them: that screen renders each registered Selectable although it never names the class. A screen that asks RewardPickers is handed what
        // RewardPickers holds; a native kind of Rewards (the special ID) is in the Rewards registry only, so only a screen that asks Rewards gets it.
        foreach ($this->panelSources() as $path => $source) {
            if (! preg_match("/permission_name\s*=\s*['\"]([^'\"]+)['\"]/", $source, $p)) {
                continue;
            }
            // a screen asks the registry for ALL of its pickers (->all()) or for ONE type (->for('achievement')): either way it renders
            // the registered Selectable without naming the class
            $drawn = [];
            if (str_contains($source, 'RewardPickers::class)->all()')) {
                $drawn = $this->registeredPickerSelectables();
            }
            if (preg_match_all("/RewardPickers::class\)->for\(\s*'([^']+)'\s*\)/", $source, $types)) {
                $byType = $this->registeredPickerSelectablesByType();
                foreach ($types[1] as $type) {
                    if (isset($byType[$type])) {
                        $drawn[] = $byType[$type];
                    }
                }
            }
            // the official-message form draws the id picker a feature registered for an audience (OfficialMessageAudiences::selector('family'))
            if (preg_match_all("/OfficialMessageAudiences::selector\(\s*'([^']+)'\s*\)/", $source, $audiences)) {
                foreach (array_unique($audiences[1]) as $audience) {
                    $picker = \App\Support\OfficialMessageAudiences::selector($audience);
                    if ($picker !== null) {
                        $drawn[] = $picker;
                    }
                }
            }
            // the official-message screens draw the id picker of an audience through their own helper: audiencePicker($form, 'field', 'bds', 'label')
            if (preg_match_all("/audiencePicker\(\s*\\\$form\s*,\s*'[^']*'\s*,\s*'([^']+)'/", $source, $helperAudiences)) {
                foreach (array_unique($helperAudiences[1]) as $audience) {
                    $picker = \App\Support\OfficialMessageAudiences::selector($audience);
                    if ($picker !== null) {
                        $drawn[] = $picker;
                    }
                }
            }
            // a reward form asks the prize kinds for the picker of one kind (PrizeKinds::of('vip')->picker()): it renders the Selectable that kind names
            if (preg_match_all("/PrizeKinds::of\(\s*'([^']+)'\s*\)->picker\(\)/", $source, $prizeKinds)) {
                foreach (array_unique($prizeKinds[1]) as $prizeKind) {
                    if (($picker = \App\Support\Rewards\PrizeKinds::of($prizeKind)->picker()) !== '') {
                        $drawn[] = $picker;
                    }
                }
            }
            // the admin positions' reward forms ask their own accessor for the ware picker (RewardItems::warePicker('by_type'), by type unless told otherwise):
            // the store's picker of that kind, asked of the catalogue itself so the answer does not depend on which feature switches are open
            if (preg_match_all("/RewardItems::warePicker\(\s*(?:'([^']*)')?\s*\)/", $source, $warePickers)) {
                foreach (array_unique($warePickers[1]) as $wareKind) {
                    $drawn[] = app(\Modules\Mall\Contracts\WareCatalog::class)->picker($wareKind !== '' ? $wareKind : \Modules\Mall\Contracts\WareCatalog::PICK_BY_TYPE);
                }
            }
            // the medal levels form picks the subject of a level from the picker a kind of medals brought (MedalKinds::subjectPicker($type)): it renders the Selectable of each live kind without naming the class
            if (str_contains($source, 'MedalKinds::subjectPicker(') && class_exists(\Modules\Achievement\Support\MedalKinds::class)) {
                foreach (\Modules\Achievement\Support\MedalKinds::types() as $medalKind) {
                    if (($picker = \Modules\Achievement\Support\MedalKinds::subjectPicker($medalKind)) !== null) {
                        $drawn[] = $picker;
                    }
                }
            }
            // a reward form asks Rewards for the pickers of its kinds (Rewards::pickers()): it renders each Selectable a kind names through RewardKind::selectable()
            if (str_contains($source, 'Rewards::class)->pickers(')) {
                $drawn = array_merge($drawn, array_values($this->rewardKindPickers()));
            }
            foreach (array_unique($drawn) as $class) {
                $found[$class][] = $p[1];
                if ($this->isDeferredAndNotInstalled(substr($path, strlen(str_replace('\\', '/', base_path())) + 1))) {
                    continue;
                }
                if (! in_array($p[1], \App\Admin\Support\HandleActionPolicy::selectables()[$class] ?? [], true)) {
                    $missing[$class][] = $p[1] . ' (' . substr($path, strlen(str_replace('\\', '/', base_path())) + 1) . ', through the registry)';
                }
            }
        }
        $this->assertSame([], $missing, 'A screen renders a Selectable HandleActionPolicy::selectables() does not list with that screen: its picker would be refused.');

        // The reward screens are registered, not named in their sources: a feature registers its screen's permission as the slot `reward.screen`, and the
        // owners of the pickers (the badges, the store, the special ids, the VIP) list that screen for their picker FROM the slot. So the slot is how
        // such a screen renders the picker, and it counts when it names a real screen (a permission_name of a panel source): a slot whose screen
        // does not exist stays unrendered and is caught below.
        $screenNames = [];
        foreach ($this->panelSources() as $source) {
            if (preg_match("/permission_name\s*=\s*['\"]([^'\"]+)['\"]/", $source, $named)) {
                $screenNames[$named[1]] = true;
            }
        }
        $slotScreens = array_map('strval', array_keys(\App\Admin\Support\PanelSlots::all('reward.screen')));
        foreach (\App\Admin\Support\HandleActionPolicy::selectables() as $class => $permissionNames) {
            foreach ($permissionNames as $permissionName) {
                if (in_array($permissionName, $slotScreens, true) && isset($screenNames[$permissionName])) {
                    $found[$class][] = $permissionName;
                }
            }
        }

        // the whole map at once: a failure here names every Selectable and screen, not the first class the loop reaches
        $notRendered = [];
        foreach (\App\Admin\Support\HandleActionPolicy::selectables() as $class => $permissionNames) {
            if (($gap = array_values(array_diff($permissionNames, $found[$class] ?? []))) !== []) {
                $notRendered[$class] = $gap;
            }
        }
        $this->assertSame([], $notRendered, 'HandleActionPolicy::selectables() lists a Selectable for screens that do not render it (Selectable => the screens).');
    }

    public function test_every_renderable_a_screen_opens_is_in_the_allow_list(): void
    {
        $missing = [];

        foreach ($this->panelSources() as $path => $source) {
            preg_match_all('/->(?:modal|expand)\(\s*(?:[^,()]*,\s*)?(\\\\?[A-Z][\w\\\\]*)::class/', $source, $matches);
            foreach (array_unique($matches[1]) as $name) {
                $class = $this->resolveClass($name, $source);
                if (! array_key_exists($class, \App\Admin\Support\HandleActionPolicy::renderables())) {
                    $missing[$class][] = $path;
                }
            }
        }

        $this->assertSame([], $missing, 'A screen opens a Renderable HandleActionPolicy::renderables() does not list.');
    }

    public function test_every_widget_form_a_routed_screen_renders_is_in_the_allow_list(): void
    {
        $missing = [];

        foreach (app('router')->getRoutes() as $route) {
            [$controller, $method] = array_pad(explode('@', $route->getActionName()), 2, null);
            if ($method === null || ! $this->isAppClass($controller) || ! method_exists($controller, $method)) {
                continue;
            }
            $reflection = new \ReflectionMethod($controller, $method);
            $file = (string) $reflection->getFileName();
            $lines = file($file);
            $body = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
            $source = file_get_contents($file);

            preg_match_all('/(?:new\s+(\\\\?[A-Z][\w\\\\]*)\s*\(|(\\\\?[A-Z][\w\\\\]*)::class)/', $body, $matches);
            foreach (array_unique(array_filter([...$matches[1], ...$matches[2]])) as $name) {
                $class = $this->resolveClass($name, $source);
                if ($this->isAppClass($class) && class_exists($class) && is_subclass_of($class, \Encore\Admin\Widgets\Form::class) && method_exists($class, 'handle')
                    && ! array_key_exists($class, \App\Admin\Support\HandleActionPolicy::forms())) {
                    $missing[$class][] = $route->uri();
                }
            }
        }

        $this->assertSame([], $missing, 'A routed screen renders a Widgets\Form HandleActionPolicy::forms() does not list: its submit would be refused.');
    }

    /** @return array<string, class-string> reward-picker type => the Selectable a provider registers for it */
    private function registeredPickerSelectablesByType(): array
    {
        $byType = [];
        foreach (['app', 'Modules'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir))) as $file) {
                $path = str_replace('\\', '/', (string) $file);
                if (! str_ends_with($path, 'Provider.php')) {
                    continue;
                }
                $source = preg_replace('~^\s*(//|\*|#).*$~m', '', file_get_contents($path));
                preg_match_all('/(?:\$pickers->|RewardPickers::class\)->)register\(\s*\'([^\']*)\'\s*,\s*[^,]*,\s*(\\\\?[A-Z][\w\\\\]*)::class/', $source, $m, PREG_SET_ORDER);
                foreach ($m as $hit) {
                    $class = $this->resolveClass($hit[2], $source);
                    if ($this->isAppClass($class) && class_exists($class) && is_subclass_of($class, \Encore\Admin\Grid\Selectable::class)) {
                        $byType[$hit[1]] = $class;
                    }
                }
                // a picker the items catalogue hands out (the store registers the product picker through the port, not by class name)
                preg_match_all('/(?:\$pickers->|RewardPickers::class\)->)register\(\s*\'([^\']*)\'\s*,\s*[^,]*,\s*app\(\\\\?App\\\\Contracts\\\\WareCatalog::class\)->picker\(\\\\?App\\\\Contracts\\\\WareCatalog::(PICK_\w+)\)/', $source, $c, PREG_SET_ORDER);
                foreach ($c as $hit) {
                    $byType[$hit[1]] = app(\Modules\Mall\Contracts\WareCatalog::class)->picker(constant(\Modules\Mall\Contracts\WareCatalog::class . '::' . $hit[2]));
                }
            }
        }

        // what RewardPickers holds while the app is up (the scan above cannot read a picker registered through a call)
        return $byType + $this->livePickers();
    }

    /**
     * @return array<string, class-string> type => the Selectable RewardPickers holds while the app is up: what a screen that asks
     * RewardPickers::for() or ->all() is handed. The store registers its product picker through the catalogue (a call, not a class name).
     */
    private function livePickers(): array
    {
        $pickers = [];
        foreach (app(\App\Support\Rewards\RewardPickers::class)->all() as $type => $picker) {
            if ($this->isPicker($picker['selectable'] ?? null)) {
                $pickers[$type] = $picker['selectable'];
            }
        }

        return $pickers;
    }

    /**
     * @return array<string, class-string> kind key => the Selectable it names through RewardKind::selectable(): what a screen that asks Rewards for the
     * pickers of its kinds is handed. A kind its provider registers (`$kinds->register(new SomeKind())`) names no class a source scan could read, so the
     * registry is asked; the legacy pickers are in it too, as LegacyKind.
     */
    private function rewardKindPickers(): array
    {
        $pickers = [];
        if (! class_exists(\Modules\Rewards\Support\RewardKinds::class)) {
            return $pickers;
        }
        foreach (app(\Modules\Rewards\Support\RewardKinds::class)->all() as $key => $kind) {
            $class = $kind->selectable()['selectable'] ?? null;
            if ($this->isPicker($class)) {
                $pickers[$key] = $class;
            }
        }

        return $pickers;
    }

    private function isPicker(?string $class): bool
    {
        return $this->isAppClass($class) && class_exists($class) && is_subclass_of($class, \Encore\Admin\Grid\Selectable::class);
    }

    /** @return list<class-string> the Selectables reward pickers are: the ones the providers register (RewardPickers::register(type, label, Selectable::class, field)) and the ones RewardPickers holds while the app is up */
    private function registeredPickerSelectables(): array
    {
        $classes = [];
        foreach (['app', 'Modules'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir))) as $file) {
                $path = str_replace('\\', '/', (string) $file);
                if (! str_ends_with($path, 'Provider.php')) {
                    continue;
                }
                $source = preg_replace('~^\s*(//|\*|#).*$~m', '', file_get_contents($path));
                preg_match_all('/(?:\$pickers->|RewardPickers::class\)->)register\(\s*\'[^\']*\'\s*,\s*[^,]*,\s*(\\\\?[A-Z][\w\\\\]*)::class/', $source, $m);
                foreach ($m[1] as $name) {
                    $class = $this->resolveClass($name, $source);
                    if ($this->isAppClass($class) && class_exists($class) && is_subclass_of($class, \Encore\Admin\Grid\Selectable::class)) {
                        $classes[$class] = $class;
                    }
                }
                preg_match_all('/(?:\$pickers->|RewardPickers::class\)->)register\(\s*\'[^\']*\'\s*,\s*[^,]*,\s*app\(\\\\?App\\\\Contracts\\\\WareCatalog::class\)->picker\(\\\\?App\\\\Contracts\\\\WareCatalog::(PICK_\w+)\)/', $source, $c);
                foreach ($c[1] as $kind) {
                    $class = app(\Modules\Mall\Contracts\WareCatalog::class)->picker(constant(\Modules\Mall\Contracts\WareCatalog::class . '::' . $kind));
                    $classes[$class] = $class;
                }
            }
        }
        foreach ($this->livePickers() as $class) {
            $classes[$class] = $class;
        }

        return array_values($classes);
    }

    // ------------------------------------------------------------ guard of the guard: what is cut and what is not

    private function callPrivate(string $method, string $source): mixed
    {
        $m = new \ReflectionMethod($this, $method);
        $m->setAccessible(true);

        return $m->invoke($this, $source);
    }

    public function test_the_registries_that_offer_pickers_are_cut_but_a_real_screen_is_still_scanned(): void
    {
        $source = "<?php\n"
            . "OfficialMessageAudiences::register('bds', \$owner, fn (array \$f) => [], \Modules\Bd\Selectables\Bds::class);\n"
            . "\$pickers->register('achievement', 'Custom achievement', \Modules\Achievement\Admin\Selectables\CustomAchievements::class, 'target4');\n"
            . "HandleActionRegistry::register('x', [\Modules\Profile\PersonalData\Selectables\Countries::class]);\n"
            . "\$grid->selector(\Modules\AgencyApp\Selectables\Agencies::class);   // a screen that really renders a picker\n";

        $cut = $this->callPrivate('withoutRegisterCalls', $source);

        $this->assertStringNotContainsString('Bds::class', $cut);
        $this->assertStringNotContainsString('CustomAchievements::class', $cut);
        $this->assertStringNotContainsString('Countries::class', $cut);
        $this->assertStringContainsString('Agencies::class', $cut, 'a screen that draws a picker is still scanned, so a missing permission is still caught');
    }

    public function test_the_pickers_no_source_names_are_read_from_the_registries(): void
    {
        // a kind its provider registers (`$kinds->register(new SomeKind())`) names its picker through RewardKind::selectable(), in no source a scan reads
        $this->assertSame(\Modules\SpecialId\Admin\Selectables\FreeSpecialIds::class, $this->rewardKindPickers()['special_id'] ?? null, 'the picker of a reward kind of Rewards is read from its registry');
        // the store registers its product picker with RewardPickers through the catalogue: a call, no class name in any source
        $this->assertSame(
            app(\Modules\Mall\Contracts\WareCatalog::class)->picker(\Modules\Mall\Contracts\WareCatalog::PICK_ALL),
            $this->livePickers()['ware'] ?? null,
            'a picker registered by a call is read from RewardPickers itself'
        );
    }

}
