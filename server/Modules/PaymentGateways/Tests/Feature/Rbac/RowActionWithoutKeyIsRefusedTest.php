<?php

namespace Modules\PaymentGateways\Tests\Feature\Rbac;

use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use App\Admin\Support\HandleActionPolicy;
use App\Models\Admin;
use Encore\Admin\Actions\GridAction;
use Encore\Admin\Grid\Actions\Delete;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * meow-live-backend#598. A row action posted without `_key` made the vendor's
 * RowAction::retrieveModel() answer false, which was handed to handle(Model $model): a TypeError and a
 * 500 instead of a refusal. The central guards (AdminHandleController and PortalHandleController) now
 * refuse it with 403 before any read, deciding "grid action" from the CLASS (GridAction: the parent of rows AND
 * of batches such as MoveGroupsGifts, which failed the same way), never the name. An Action that is not a grid
 * action takes no row and still runs without a key.
 */
class RowActionWithoutKeyIsRefusedTest extends TestCase
{
    use RequiresFeatures;

    /** @var list<string> the features whose tables and screens these tests read */
    protected array $needsFeatures = ['AgencyApp', 'PaymentGateways'];

    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL admin schema, but the test DB is not MySQL.');
        }
        Cache::flush();
    }

    private function platformAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i598_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'i598', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function send(Admin $actor, array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', $data);
    }

    /** @return array<string, int> */
    private function fingerprint(): array
    {
        $out = [];
        foreach (['users', 'delete_accounts', 'admin_users', 'agencies', 'packs'] as $table) {
            $out[$table] = (int) DB::table($table)->count();
        }
        $out['users.coin_balance'] = (int) DB::table('users')->sum('coin_balance');

        return $out;
    }

    /** @return array<string, array{0: string, 1: ?string}> short name => [action class, a model the policy accepts] */
    public static function rowActions(): array
    {
        $found = [];
        foreach (HandleActionPolicy::actions() as $class => $meta) {
            if (is_subclass_of($class, GridAction::class)) {
                $found[substr($class, (int) strrpos($class, '\\') + 1)] = [$class, $meta['models'][0] ?? null];
            }
        }
        $found['Delete (generic)'] = [Delete::class, \App\Models\DeleteAccount::class];

        return $found;
    }

    private function payload(string $class, ?string $model, array $extra = []): array
    {
        return array_filter([
            '_action' => str_replace('\\', '_', $class),
            '_model' => $model === null ? null : str_replace('\\', '_', $model),
        ], fn ($v) => $v !== null) + $extra;
    }

    public function test_every_row_action_the_policy_lists_is_checked_here(): void
    {
        $this->assertArrayHasKey('MoveGroupsGifts', self::rowActions(), 'the batch actions are part of this check');
        $this->assertArrayHasKey('MoveGroupEmoji', self::rowActions());
        $this->assertGreaterThan(20, count(self::rowActions()), 'the policy lists far more row actions than this: did ACTIONS change shape?');
    }

    /** @dataProvider keyShapes */
    public function test_a_row_action_without_a_key_is_refused_and_writes_nothing($key): void
    {
        $actor = $this->platformAdmin();
        $before = $this->fingerprint();
        $extra = $key === 'absent' ? [] : ['_key' => $key];

        foreach (self::rowActions() as $name => [$class, $model]) {
            $response = $this->send($actor, $this->payload($class, $model, $extra));

            $this->assertSame(403, $response->getStatusCode(), "{$name} without a key answered " . $response->getStatusCode());
        }

        $this->assertSame($before, $this->fingerprint(), 'a refused request wrote');
    }

    public static function keyShapes(): array
    {
        return ['absent' => ['absent'], 'empty' => [''], 'zero (falsy for the vendor)' => ['0']];
    }

    public function test_a_general_action_without_a_key_still_runs(): void
    {
        $actor = $this->platformAdmin();

        $request = Request::create('/admin/_handle_action_', 'POST', ['_action' => 'x']);
        $this->assertFalse(HandleActionPolicy::rowActionWithoutKey(\Modules\PaymentGateways\Admin\Actions\UsersChargeAction::class, $request));
        $this->assertFalse(HandleActionPolicy::rowActionWithoutKey(\Modules\AgencyApp\Actions\EarningsAction::class, $request));

        // reaches the action itself (which answers with its own error toast), not the guard
        $response = $this->send($actor, $this->payload(\Modules\PaymentGateways\Admin\Actions\UsersChargeAction::class, null, [
            'userId' => 0, 'charge_type' => 'increment', 'amount' => 1, 'admin_note' => 'qa note for the charge',
        ]));

        $this->assertSame(200, $response->getStatusCode(), 'a general action was refused or crashed without a key');
    }

    public function test_a_row_action_with_a_key_is_not_stopped_by_the_new_guard(): void
    {
        $actor = $this->platformAdmin();
        $userId = (int) DB::table('users')->insertGetId([
            'name' => 'i598-u', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->send($actor, $this->payload(\Modules\Games\Admin\Actions\CanPlaySwitchAction::class, \App\Models\User::class, ['_key' => $userId]));

        $this->assertNotSame(403, $response->getStatusCode(), 'a row action with its key was refused');
    }

    public function test_the_class_decides_not_the_name(): void
    {
        $request = Request::create('/x', 'POST');

        $this->assertTrue(HandleActionPolicy::rowActionWithoutKey(\App\Admin\Actions\DeleteRole::class, $request));
        $this->assertTrue(HandleActionPolicy::rowActionWithoutKey(Delete::class, $request));
        $this->assertTrue(HandleActionPolicy::rowActionWithoutKey(\Modules\Gifts\Actions\MoveGroupsGifts::class, $request), 'a BatchAction needs its key too');
        $this->assertFalse(HandleActionPolicy::rowActionWithoutKey(\App\Admin\Actions\BanUser::class, $request), 'BanUser is not a grid action');
        $this->assertFalse(HandleActionPolicy::rowActionWithoutKey('No\\Such\\Class', $request), 'an unknown class must not be autoloaded into a verdict');
        $this->assertFalse(HandleActionPolicy::rowActionWithoutKey(\App\Admin\Actions\DeleteRole::class, Request::create('/x', 'POST', ['_key' => 5])));
    }

    /** @dataProvider portals */
    public function test_the_portals_refuse_a_row_action_without_a_key_before_the_vendor_runs(string $controller): void
    {
        $m = new \ReflectionMethod($controller, 'allowedActions');
        $m->setAccessible(true);
        $allowed = $m->invoke(app($controller));

        $checked = 0;
        foreach ($allowed as $class => $model) {
            if (! is_subclass_of($class, GridAction::class)) {
                continue;
            }
            $checked++;
            $request = Request::create('/portal/_handle_action_', 'POST', array_filter([
                '_action' => str_replace('\\', '_', $class),
                '_model' => $model === null ? null : str_replace('\\', '_', $model),
            ]));

            try {
                app($controller)->handleAction($request);
                $this->fail("{$controller} ran {$class} without a key");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode(), $class);
            }
        }

        $this->assertGreaterThan(0, $checked, "{$controller} lists no row action");
    }

    public static function portals(): array
    {
        return [
            'country' => [\Modules\AdminPositions\Country\Http\Controllers\Portal\HandleController::class],
            'region' => [\Modules\AdminPositions\Region\Http\Controllers\HandleController::class],
        ];
    }
}
