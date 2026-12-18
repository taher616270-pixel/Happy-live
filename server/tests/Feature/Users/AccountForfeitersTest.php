<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Admin\Actions\DeleteUser;
use App\Admin\Actions\SoftDeleteUserAccount;
use App\Models\User;
use App\Support\Account\AccountForfeiters;
use App\Support\Account\AccountForfeitRefused;
use App\Support\FeatureSwitch;
use Encore\Admin\Auth\Database\Administrator as AdminAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppliesPanelBans;
use Tests\Concerns\HasAFeatureMap;
use Tests\TestCase;

/**
 * The rule: what a deleted account holds becomes the app's profit, recorded. The base keeps a list of settlers (a feature that holds a
 * balance registers its own) and runs them inside every delete, before deleted_at is written; one that fails refuses the delete.
 * The settlers here are stand-ins: "balance" is the users.name column, which a settler zeroes (a write the rollback must undo).
 */
final class AccountForfeitersTest extends TestCase
{
    use AppliesPanelBans;
    use HasAFeatureMap;
    use DatabaseTransactions;

    private AccountForfeiters $forfeiters;

    /** @var list<array<string,mixed>> */
    private array $seen = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->useAStandInFeatureMapWhenTheRealOneIsEmpty();
        $this->forfeiters = new AccountForfeiters();
        $this->app->instance(AccountForfeiters::class, $this->forfeiters);
        // the registry here is a fresh one with the test's own settlers: the real modules' declarations (agencies, bd: account_settlers) would make it
        // refuse every delete of those subjects for want of their real settlers. A test of the declarations sets its own (declareFeature, or null for the files)
        AccountForfeiters::declaredBy(fn () => []);
    }

    protected function tearDown(): void
    {
        AccountForfeiters::declaredBy(null);
        FeatureSwitch::useManifests(null);
        parent::tearDown();
    }

    private function user(): User
    {
        return $this->appUser(['name' => 'balance-100']);
    }

    /** a settler that records the entity it was given and what it could still read of the row, and zeroes the stand-in balance */
    private function recording(string $feature = 'af_one'): void
    {
        $this->forfeiters->register($feature, 'user', function (int $id): array {
            $row = User::withTrashed()->find($id);
            $this->seen[] = ['id' => $id, 'deleted_at' => $row?->deleted_at, 'name' => $row?->name];
            User::withTrashed()->whereKey($id)->update(['name' => 'zeroed']);

            return [['kind' => 'coins', 'unit' => 'coin', 'amount' => 100]];
        });
    }

    private function failing(string $feature = 'af_two', string $subject = 'user'): void
    {
        $this->forfeiters->register($feature, $subject, function (int $id): array {
            throw new \RuntimeException('ledger down');
        });
    }

    private function panelSuperAdmin(): AdminAccount
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'afs_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'af super', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = (int) (DB::table('admin_roles')->where('slug', 'administrator')->value('id') ?? DB::table('admin_roles')->insertGetId(['name' => 'Administrator', 'slug' => 'administrator', 'created_at' => now(), 'updated_at' => now()]));
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return AdminAccount::findOrFail($id);
    }

    private function adminRow(): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email' => 'af_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'af bd', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_registered_settler_runs_in_a_soft_delete_before_deleted_at_is_written(): void
    {
        $this->recording();
        $user = $this->user();

        $user->delete();

        $this->assertCount(1, $this->seen);
        $this->assertSame($user->id, $this->seen[0]['id']);
        $this->assertNull($this->seen[0]['deleted_at'], 'the row is not deleted yet when the balance is recorded');
        $this->assertSame('balance-100', $this->seen[0]['name']);
        $this->assertNotNull(User::withTrashed()->find($user->id)->deleted_at);
        $this->assertSame('zeroed', User::withTrashed()->find($user->id)->name);
    }

    public function test_run_returns_what_the_settlers_did_with_their_feature(): void
    {
        $this->recording();

        $this->assertSame([['feature' => 'af_one', 'kind' => 'coins', 'unit' => 'coin', 'amount' => 100]], $this->forfeiters->run('user', 1));
    }

    public function test_a_failing_settler_cancels_the_delete_and_undoes_the_earlier_settlers(): void
    {
        $this->recording('af_one');
        $this->failing();
        $user = $this->user();

        try {
            $user->delete();
            $this->fail('the delete must be refused');
        } catch (AccountForfeitRefused $e) {
            $this->assertStringNotContainsString('af_two', $e->getMessage(), 'the message does not leak feature names');
        }

        $fresh = User::withTrashed()->find($user->id);
        $this->assertNotNull($fresh, 'the user is still there');
        $this->assertNull($fresh->deleted_at);
        $this->assertSame('balance-100', $fresh->name, "the first settler's write was rolled back with the delete");
    }

    public function test_a_failing_settler_also_stops_a_hard_delete(): void
    {
        $this->failing();
        $user = $this->user();

        try {
            $user->forceDelete();
            $this->fail('the delete must be refused');
        } catch (AccountForfeitRefused) {
        }
        $this->assertNotNull(User::withTrashed()->find($user->id));
    }

    public function test_a_settler_that_does_not_return_a_list_refuses_the_delete(): void
    {
        $this->forfeiters->register('af_two', 'user', fn (int $id) => null);
        $user = $this->user();

        $this->expectException(AccountForfeitRefused::class);
        $user->delete();
    }

    public function test_a_closed_feature_still_settles_and_never_blocks_the_delete(): void
    {
        // the switch (app_features) closes the USE of a feature, not the settling of its balances
        FeatureSwitch::useManifests(fn () => ['af_closed' => ['slug' => 'af_closed', 'module' => 'AfClosed', 'app_switch' => 'af_closed']]);
        DB::table('app_features')->updateOrInsert(['slug' => 'af_closed'], ['name' => 'af_closed', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\AppFeatureService::forgetStatus('af_closed');
        $asked = false;
        $this->forfeiters->register('af_closed', 'user', function (int $id) use (&$asked): array {
            $asked = true;

            return [];
        });
        $user = $this->user();

        $user->delete();

        $this->assertTrue($asked, 'a closed feature is still asked to settle');
        $this->assertNotNull(User::withTrashed()->find($user->id)->deleted_at, 'and its switch never keeps an account from being deleted');
    }

    /** a feature that declares balances (feature.json account_settlers) and has its tables here, with no settler registered */
    private function declareFeature(string $slug, array $subjects, array $tables): void
    {
        AccountForfeiters::declaredBy(fn () => [$slug => ['subjects' => $subjects, 'tables' => $tables]]);
    }

    public function test_a_declared_feature_with_its_tables_and_no_registered_settler_refuses_every_delete_path(): void
    {
        $this->declareFeature('af_unloaded', ['user'], ['users']); // 'users' exists: the feature is installed here
        $user = $this->user();

        try {
            $user->delete();
            $this->fail('the delete must be refused');
        } catch (AccountForfeitRefused) {
        }
        $this->assertNull(User::withTrashed()->find($user->id)->deleted_at);

        // the trashed accounts page's "remove": a deleted account whose feature is not loaded cannot be removed either
        AccountForfeiters::declaredBy(fn () => []);
        $trashed = $this->user();
        $trashed->delete();
        $this->declareFeature('af_unloaded', ['user'], ['users']);
        \Encore\Admin\Facades\Admin::guard()->setUser($this->panelSuperAdmin());
        (new SoftDeleteUserAccount($trashed->id))->handle(new User(), Request::create('/x', 'POST', ['id' => $trashed->id]));
        $this->assertNotNull(User::withTrashed()->find($trashed->id), 'the removal is refused: the row and its balances stay');
    }

    public function test_a_declared_feature_is_fine_when_its_settler_is_registered_or_it_is_not_installed_or_declares_another_kind(): void
    {
        $this->declareFeature('af_unloaded', ['user'], ['users']);
        $this->forfeiters->register('af_unloaded', 'user', fn (int $id): array => []);
        $this->user()->delete(); // registered: fine

        $this->declareFeature('af_absent', ['user'], ['af_no_such_table']);
        $this->user()->delete(); // no tables here: not installed, nothing to settle

        $this->declareFeature('af_agency_only', ['agency'], ['users']);
        $this->user()->delete(); // declares agencies only
        $this->assertTrue(true);
    }

    public function test_the_features_declarations_are_read_from_the_files_of_the_modules(): void
    {
        AccountForfeiters::declaredBy(null);
        $dir = base_path('Modules');
        $declared = [];
        foreach (glob($dir . '/*/feature.json') ?: [] as $file) {
            $m = json_decode((string) file_get_contents($file), true);
            if (is_array($m['account_settlers'] ?? null)) {
                $declared[$m['slug']] = $m['account_settlers'];
            }
        }
        // whatever the files declare is a list of known kinds (an unknown kind would never be asked)
        foreach ($declared as $slug => $subjects) {
            $this->assertSame([], array_diff($subjects, AccountForfeiters::SUBJECTS), $slug);
        }
        $this->assertTrue(true);
    }
    public function test_the_trashed_accounts_remove_button_runs_the_settlers_before_the_row_goes(): void
    {
        $this->recording();
        $user = $this->user();
        $user->delete();
        $this->seen = [];

        \Encore\Admin\Facades\Admin::guard()->setUser($this->panelSuperAdmin());
        (new SoftDeleteUserAccount($user->id))->handle(new User(), Request::create('/x', 'POST', ['id' => $user->id]));

        $this->assertCount(1, $this->seen, 'path 3: the forceDelete of the trashed account passes through the settlers');
        $this->assertNull(User::withTrashed()->find($user->id), 'and the row is gone');
    }

    public function test_the_trashed_accounts_remove_button_keeps_the_account_when_a_settler_fails(): void
    {
        $user = $this->user();
        $user->delete();
        $this->failing();

        \Encore\Admin\Facades\Admin::guard()->setUser($this->panelSuperAdmin());
        (new SoftDeleteUserAccount($user->id))->handle(new User(), Request::create('/x', 'POST', ['id' => $user->id]));

        $this->assertNotNull(User::withTrashed()->find($user->id), 'the account stays, with its balances');
    }

    public function test_deleting_the_account_from_the_app_runs_the_settlers_and_a_failure_keeps_the_account(): void
    {
        $this->recording();
        $user = $this->user();
        $this->withHeaders(['Authorization' => 'Bearer ' . $user->createToken('api_token')->plainTextToken])->postJson('/api/account/delete', [])->assertOk();
        $this->assertCount(1, $this->seen, 'path 1');

        $this->failing();
        $second = $this->user();
        $this->flushHeaders();
        $this->withHeaders(['Authorization' => 'Bearer ' . $second->createToken('api_token')->plainTextToken])->postJson('/api/account/delete', []);

        $this->assertNull(User::withTrashed()->find($second->id)->deleted_at, 'the app delete is refused');
        $this->assertSame(1, $second->tokens()->count(), 'and the sessions were not ended');
    }

    public function test_a_model_delete_from_the_users_grid_runs_the_settlers(): void
    {
        $this->recording();
        $user = $this->user();

        User::query()->find($user->id)->delete();

        $this->assertCount(1, $this->seen, 'path 2');
    }

    public function test_the_cleanup_after_the_restore_period_goes_through_the_settlers_too(): void
    {
        $this->recording();
        $user = $this->user();
        $user->delete();
        $this->seen = [];

        User::withTrashed()->find($user->id)->forceDelete();

        $this->assertCount(1, $this->seen, 'path 4');
    }

    public function test_deleting_a_panel_account_runs_the_bd_settlers_with_its_id_before_the_row_goes(): void
    {
        $got = [];
        $this->forfeiters->register('af_bd', 'bd', function (int $id) use (&$got): array {
            $got[] = [$id, DB::table('admin_users')->where('id', $id)->exists()];

            return [['kind' => 'usd', 'unit' => 'usd', 'amount' => 5]];
        });
        $adminId = $this->adminRow();

        \Encore\Admin\Facades\Admin::guard()->setUser($this->panelSuperAdmin());
        (new DeleteUser())->handle(\App\Models\Admin::findOrFail($adminId));

        $this->assertSame([[$adminId, true]], $got, 'path 5');
        $this->assertDatabaseMissing('admin_users', ['id' => $adminId, 'deleted_at' => null]);
    }

    public function test_a_failing_bd_settler_keeps_the_panel_account(): void
    {
        $this->failing('af_bd', 'bd');
        $adminId = $this->adminRow();

        \Encore\Admin\Facades\Admin::guard()->setUser($this->panelSuperAdmin());
        (new DeleteUser())->handle(\App\Models\Admin::findOrFail($adminId));

        $this->assertDatabaseHas('admin_users', ['id' => $adminId]);
    }

    public function test_the_settler_is_told_who_deletes_and_the_question_is_true_only_during_the_delete(): void
    {
        $asked = [];
        $this->forfeiters->register('af_one', 'user', function (int $id, string $actor) use (&$asked): array {
            $asked[] = [$actor, $this->forfeiters->deletingUser($id), $this->forfeiters->deletingUser($id + 1)];

            return [];
        });
        $this->assertNull($this->forfeiters->deletingUser(1));

        $this->user()->delete();
        $swept = $this->user();
        $this->forfeiters->as('sweep', $swept->id, fn () => $swept->delete());

        $first = $asked[0];
        $this->assertSame(['admin', 'admin'], [$first[0], $first[1]], 'an unlabelled delete is the panel');
        $this->assertNull($first[2], 'only the user being deleted');
        $this->assertSame(['sweep', 'sweep'], [$asked[1][0], $asked[1][1]]);
        $this->assertNull($this->forfeiters->deletingUser(1), 'and not after it');
    }

    public function test_current_is_the_innermost_run_and_is_empty_after_it_even_when_it_threw(): void
    {
        $inner = [];
        $this->forfeiters->register('af_agency', 'agency', function (int $id) use (&$inner): array {
            $inner[] = $this->forfeiters->current();
            $this->forfeiters->run('bd', 77); // an agency's delete deletes its admin inside

            $inner[] = $this->forfeiters->current(); // the parent's context is still there

            return [];
        });
        $this->forfeiters->register('af_bd', 'bd', function (int $id) use (&$inner): array {
            $inner[] = $this->forfeiters->current();

            return [];
        });

        $this->assertNull($this->forfeiters->current());
        $this->forfeiters->run('agency', 5);

        $this->assertSame([['subject' => 'agency', 'id' => 5, 'actor' => 'admin', 'round' => 1, 'feature' => 'af_agency'], ['subject' => 'bd', 'id' => 77, 'actor' => 'admin', 'round' => 1, 'feature' => 'af_bd'], ['subject' => 'agency', 'id' => 5, 'actor' => 'admin', 'round' => 1, 'feature' => 'af_agency']], $inner);
        $this->assertNull($this->forfeiters->current());

        $this->failing('af_two', 'bd');
        try {
            $this->forfeiters->run('bd', 9);
        } catch (AccountForfeitRefused) {
        }
        $this->assertNull($this->forfeiters->current(), 'cleared after an exception too');
    }

    public function test_the_app_delete_is_labelled_self(): void
    {
        $actor = null;
        $this->forfeiters->register('af_one', 'user', function (int $id, string $a) use (&$actor): array {
            $actor = $a;

            return [];
        });
        $user = $this->user();

        $this->withHeaders(['Authorization' => 'Bearer ' . $user->createToken('api_token')->plainTextToken])->postJson('/api/account/delete', [])->assertOk();

        $this->assertSame('self', $actor);
    }

    public function test_settlers_run_by_priority_then_registration_order(): void
    {
        $order = [];
        foreach ([['af_c', 100], ['af_a', 100], ['af_first', AccountForfeiters::FIRST]] as [$feature, $priority]) {
            $this->forfeiters->register($feature, 'user', function (int $id) use (&$order, $feature): array {
                $order[] = $feature;

                return [];
            }, $priority);
        }

        $this->forfeiters->run('user', 1);

        $this->assertSame(['af_first', 'af_c', 'af_a'], $order);
        $this->assertSame(['af_first', 'af_c', 'af_a'], $this->forfeiters->featuresFor('user'));
    }

    public function test_a_settler_can_refuse_the_delete_with_a_message_the_admin_reads(): void
    {
        $this->recording();
        $this->forfeiters->register('af_two', 'user', function (int $id): array {
            throw \App\Support\Account\AccountForfeitRefused::blocked('A withdrawal is pending');
        });
        $user = $this->user();

        try {
            $user->delete();
            $this->fail('the delete must be refused');
        } catch (AccountForfeitRefused $e) {
            $this->assertSame('A withdrawal is pending', $e->getMessage());
        }
        $this->assertSame('balance-100', User::withTrashed()->find($user->id)->name, 'everything rolled back');
        $this->assertNull(User::withTrashed()->find($user->id)->deleted_at);
    }

    /** a wildcard-holding panel account that may use the users page's REST routes */
    private function restSuperAdmin(): \App\Models\Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'afr_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'af rest', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $wild = (int) (DB::table('admin_permissions')->where('slug', '*')->value('id') ?? DB::table('admin_permissions')->insertGetId(['name' => '*', 'slug' => '*', 'created_at' => now(), 'updated_at' => now()]));
        $role = (int) DB::table('admin_roles')->insertGetId(['name' => 'afwild', 'slug' => 'afwild' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $wild, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();

        return \App\Models\Admin::findOrFail($id);
    }

    private function restDelete(int|string $adminId): \Illuminate\Testing\TestResponse
    {
        $this->actingAs($this->restSuperAdmin(), 'admin');

        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->delete('/admin/auth/users/' . $adminId);
    }

    public function test_the_rest_delete_of_a_panel_account_runs_the_bd_settlers_before_the_row_goes_and_sends_no_agency_event(): void
    {
        $got = [];
        $this->forfeiters->register('af_bd', 'bd', function (int $id) use (&$got): array {
            $got[] = [$id, DB::table('admin_users')->where('id', $id)->exists()];

            return [['kind' => 'usd', 'unit' => 'usd', 'amount' => 5]];
        });
        $announced = 0;
        \Illuminate\Support\Facades\Event::listen(\App\Events\Admin\AdminUserDeleting::class, function () use (&$announced) {
            $announced++;
        });
        $adminId = $this->adminRow();

        $this->restDelete($adminId)->assertOk();

        $this->assertSame([[$adminId, true]], $got, 'the route DELETE /admin/auth/users/{id} settles the BD');
        $this->assertDatabaseMissing('admin_users', ['id' => $adminId]); // hard, as before
        $this->assertSame(0, $announced, 'the agency cleanup event is the Delete button\'s, not the REST route\'s (an agency owner\'s agency is never touched here)');
    }

    public function test_the_rest_delete_is_refused_with_the_message_and_keeps_the_account_when_a_settler_refuses(): void
    {
        $this->forfeiters->register('af_bd', 'bd', function (int $id): array {
            throw AccountForfeitRefused::blocked('A withdrawal is pending');
        });
        $adminId = $this->adminRow();

        $response = $this->restDelete($adminId);

        $this->assertSame('A withdrawal is pending', $response->json('message'), 'the admin reads the refusal, not a generic text');
        $this->assertFalse($response->json('status'));
        $this->assertLessThan(500, $response->getStatusCode());
        $this->assertDatabaseHas('admin_users', ['id' => $adminId]);
    }

    public function test_the_rest_batch_is_one_transaction_a_failure_after_the_settlers_undoes_them(): void
    {
        $user = $this->user();
        $this->forfeiters->register('af_bd', 'bd', function (int $id) use ($user): array {
            User::whereKey($user->id)->update(['name' => 'zeroed']);

            return [];
        });
        $first = $this->adminRow();
        $second = $this->adminRow();
        // the second account's delete fails after the first one went and both were settled
        \Illuminate\Support\Facades\Event::listen('eloquent.deleting: ' . \Encore\Admin\Auth\Database\Administrator::class, function ($admin) use ($second) {
            if ((int) $admin->getKey() === $second) {
                throw new \RuntimeException('second delete down');
            }
        });

        $response = $this->restDelete($first . ',' . $second);

        $this->assertFalse($response->json('status'));
        $this->assertDatabaseHas('admin_users', ['id' => $first]);
        $this->assertDatabaseHas('admin_users', ['id' => $second]);
        $this->assertSame('balance-100', User::find($user->id)->name, 'the settler writes were rolled back with the batch');
    }

    public function test_a_listener_that_throws_after_the_settlers_rolls_the_user_delete_back(): void
    {
        $this->recording();
        \Illuminate\Support\Facades\Event::listen(\App\Events\Users\UserDeleting::class, function () {
            throw new \RuntimeException('later listener down');
        });
        $user = $this->user();

        try {
            $user->delete();
            $this->fail('should throw');
        } catch (\RuntimeException $e) {
            $this->assertSame('later listener down', $e->getMessage());
        }

        $fresh = User::withTrashed()->find($user->id);
        $this->assertSame('balance-100', $fresh->name, 'the settler write was rolled back');
        $this->assertNull($fresh->deleted_at);
        $this->assertNull($this->forfeiters->current());
    }

    public function test_a_listener_that_throws_after_the_settlers_rolls_the_hard_delete_back(): void
    {
        $user = $this->user();
        $user->delete();
        User::withTrashed()->whereKey($user->id)->update(['name' => 'balance-100']);
        $this->recording();
        \Illuminate\Support\Facades\Event::listen(\App\Events\Users\UserDeleting::class, function () {
            throw new \RuntimeException('later listener down');
        });

        try {
            User::withTrashed()->find($user->id)->forceDelete();
            $this->fail('should throw');
        } catch (\RuntimeException) {
        }

        $fresh = User::withTrashed()->find($user->id);
        $this->assertNotNull($fresh, 'the row is kept');
        $this->assertSame('balance-100', $fresh->name);
        $this->assertNull($this->forfeiters->current());
    }

    public function test_a_failure_after_the_bd_settlers_rolls_the_panel_button_delete_back(): void
    {
        $user = $this->user();
        $this->forfeiters->register('af_bd', 'bd', function (int $id) use ($user): array {
            User::whereKey($user->id)->update(['name' => 'zeroed']);

            return [];
        });
        $adminId = $this->adminRow();
        \Illuminate\Support\Facades\Event::listen('eloquent.deleting: ' . \App\Models\Admin::class, function () {
            throw new \RuntimeException('later listener down');
        });

        try {
            \Encore\Admin\Facades\Admin::guard()->setUser($this->panelSuperAdmin());
            (new DeleteUser())->handle(\App\Models\Admin::findOrFail($adminId));
            $this->fail('should throw');
        } catch (\RuntimeException) {
        }

        $this->assertSame('balance-100', User::find($user->id)->name, 'the settler write was rolled back');
        $this->assertDatabaseHas('admin_users', ['id' => $adminId]);
    }

    public function test_deleting_through_the_admin_model_settles_the_bd_too(): void
    {
        $got = [];
        $this->forfeiters->register('af_bd', 'bd', function (int $id) use (&$got): array {
            $got[] = $id;

            return [];
        });
        $adminId = $this->adminRow();

        \App\Models\Admin::findOrFail($adminId)->delete();

        $this->assertSame([$adminId], $got);
    }

    public function test_a_failure_after_the_bd_settlers_rolls_back_a_delete_through_the_admin_model(): void
    {
        $user = $this->user();
        $this->forfeiters->register('af_bd', 'bd', function (int $id) use ($user): array {
            User::whereKey($user->id)->update(['name' => 'zeroed']);

            return [];
        });
        $adminId = $this->adminRow();
        \Illuminate\Support\Facades\Event::listen('eloquent.deleting: ' . \App\Models\Admin::class, function () {
            throw new \RuntimeException('later listener down');
        });

        try {
            \App\Models\Admin::findOrFail($adminId)->delete();
            $this->fail('should throw');
        } catch (\RuntimeException) {
        }

        $this->assertSame('balance-100', User::find($user->id)->name, 'the settler write was rolled back');
        $this->assertNull(DB::table('admin_users')->where('id', $adminId)->value('deleted_at'));
    }
    public function test_run_outside_any_transaction_undoes_the_first_settler_when_the_second_fails(): void
    {
        // an agency's delete: run('agency') is called by code that holds no transaction of its own
        $user = $this->user();
        $this->forfeiters->register('af_one', 'agency', function (int $id) use ($user): array {
            User::whereKey($user->id)->update(['name' => 'zeroed']);

            return [['kind' => 'coins', 'unit' => 'coin', 'amount' => 1]];
        });
        $this->failing('af_two', 'agency');
        $level = DB::transactionLevel();

        try {
            $this->forfeiters->run('agency', 5);
            $this->fail('refused');
        } catch (AccountForfeitRefused) {
        }

        $this->assertSame('balance-100', User::find($user->id)->name, 'the first settler write was rolled back');
        $this->assertSame($level, DB::transactionLevel());
    }

    /** a ledger that refuses one line per key, as the wallet's does: key => amount */
    private array $ledger = [];

    private function ledgerSettler(): void
    {
        $this->forfeiters->register('af_one', 'user', function (int $id): array {
            $coins = (int) substr((string) User::withTrashed()->find($id)->name, strlen('coins-'));
            if ($coins === 0) {
                return [];
            }
            $key = 'forfeit:' . $id . ':coins:' . $this->forfeiters->current()['round'];
            if (isset($this->ledger[$key])) {
                throw new \LogicException("IdempotencyKeyConflict {$key}");
            }
            $this->ledger[$key] = $coins;
            User::withTrashed()->whereKey($id)->update(['name' => 'coins-0']);

            return [['kind' => 'coins', 'unit' => 'coin', 'amount' => $coins]];
        });
    }

    public function test_every_run_of_a_user_has_its_own_round_so_delete_restore_delete_again_records_each_time(): void
    {
        $this->ledgerSettler();
        $user = $this->appUser(['name' => 'coins-500']);
        $user->delete();
        $this->assertSame(['forfeit:' . $user->id . ':coins:1' => 500], $this->ledger);

        // restored, earns 300 and is deleted again: a different amount
        User::onlyTrashed()->find($user->id)->restore();
        User::whereKey($user->id)->update(['name' => 'coins-300']);
        User::find($user->id)->delete();

        // restored, earns 300 again and is deleted: the SAME amount as the line before, still its own line
        User::onlyTrashed()->find($user->id)->restore();
        User::whereKey($user->id)->update(['name' => 'coins-300']);
        User::find($user->id)->delete();

        $rounds = array_keys($this->ledger);
        $this->assertCount(3, $this->ledger, 'three give-ups, three lines: none refused, none lost');
        $this->assertSame([500, 300, 300], array_values($this->ledger));
        $this->assertCount(3, array_unique($rounds), 'a round is never used twice for one user');
        $this->assertSame('coins-0', User::withTrashed()->find($user->id)->name);
    }

    public function test_the_round_is_constant_inside_one_run_and_counted_per_user(): void
    {
        $seen = [];
        $this->forfeiters->register('af_one', 'user', function (int $id) use (&$seen): array {
            $seen[] = [$id, $this->forfeiters->current()['round']];
            $seen[] = [$id, $this->forfeiters->current()['round']];

            return [];
        });
        $a = $this->user();
        $b = $this->user();

        $a->delete();
        $b->delete();

        $this->assertSame([[$a->id, 1], [$a->id, 1], [$b->id, 1], [$b->id, 1]], $seen);
        $this->assertSame(1, (int) DB::table('users')->where('id', $a->id)->value('forfeit_round'));
    }

    public function test_restoring_an_account_settles_a_credit_that_landed_late(): void
    {
        $this->recording();
        $user = $this->user();
        $user->delete();
        $this->assertSame('zeroed', User::withTrashed()->find($user->id)->name);
        User::withTrashed()->whereKey($user->id)->update(['name' => 'late-credit']); // a queued payout landed on the deleted row
        $this->seen = [];

        User::onlyTrashed()->find($user->id)->restore();

        $this->assertCount(1, $this->seen, 'the restore settles again');
        $this->assertSame('zeroed', User::find($user->id)->name, 'the restored account comes back with nothing');
    }

    public function test_a_listener_that_halts_the_restore_rolls_the_settling_back_too(): void
    {
        $this->recording();
        $user = $this->user();
        $user->delete();
        User::withTrashed()->whereKey($user->id)->update(['name' => 'late-credit']);
        User::restoring(fn () => false);
        $round = (int) DB::table('users')->where('id', $user->id)->value('forfeit_round');

        $result = User::onlyTrashed()->find($user->id)->restore();

        $this->assertFalse($result);
        $fresh = User::withTrashed()->find($user->id);
        $this->assertNotNull($fresh->deleted_at, 'still deleted');
        $this->assertSame('late-credit', $fresh->name, 'the settling of the halted restore was rolled back');
        $this->assertSame($round, (int) $fresh->forfeit_round);
    }

    public function test_a_listener_that_halts_the_delete_rolls_the_settling_back_and_the_delete_answers_false(): void
    {
        $this->recording();
        User::deleting(fn () => false);
        $user = $this->user();

        $result = $user->delete();

        $this->assertFalse($result);
        $fresh = User::withTrashed()->find($user->id);
        $this->assertNull($fresh->deleted_at);
        $this->assertSame('balance-100', $fresh->name, 'the balance was not given up: the delete did not happen');
        $this->assertNull($this->forfeiters->current());
    }

    public function test_the_actor_belongs_to_the_user_it_was_set_for(): void
    {
        $seen = [];
        $this->forfeiters->register('af_one', 'user', function (int $id, string $actor) use (&$seen): array {
            $seen[$id] = $actor;

            return [];
        });
        $me = $this->user();
        $other = $this->user();

        $this->forfeiters->as('self', $me->id, function () use ($me, $other) {
            $other->delete(); // another account deleted inside: the panel's, never "self"
            $me->delete();
        });

        $this->assertSame('admin', $seen[$other->id]);
        $this->assertSame('self', $seen[$me->id]);
    }

    public function test_the_actor_is_restored_when_the_block_ends_even_when_it_threw_and_bad_actors_are_refused(): void
    {
        $seen = [];
        $this->forfeiters->register('af_one', 'user', function (int $id, string $actor) use (&$seen): array {
            $seen[] = $actor;

            return [];
        });
        $user = $this->user();
        try {
            $this->forfeiters->as('sweep', $user->id, function () {
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
        }
        $this->forfeiters->run('user', $user->id);
        $this->assertSame(['admin'], $seen, 'after the block (it threw) the label is gone');

        $this->expectException(\InvalidArgumentException::class);
        $this->forfeiters->as('root', $user->id, fn () => null);
    }

    public function test_deleting_user_answers_only_for_a_user_run_of_that_id(): void
    {
        $answers = [];
        $this->forfeiters->register('af_agency', 'agency', function (int $id) use (&$answers): array {
            $answers[] = $this->forfeiters->deletingUser($id);

            return [];
        });

        $this->forfeiters->run('agency', 42);

        $this->assertSame([null], $answers, 'an agency with the number of a user is not that user being deleted');
    }

    public function test_the_nightly_sweep_labels_its_deletes_sweep_and_one_refusal_does_not_stop_the_rest(): void
    {
        \App\Support\FeatureCalls::flush(); // the wallet's own forfeit call is not under test here: a stand-in answers it (the sweep asks with require())
        \App\Support\FeatureCalls::register('wallet.forfeit_account', 'wallet', fn () => []);
        $labels = [];
        $refuse = null;
        $this->forfeiters->register('af_one', 'user', function (int $id, string $actor) use (&$labels, &$refuse): array {
            $labels[$id] = $actor;
            if ($id === $refuse) {
                throw AccountForfeitRefused::blocked('kept');
            }

            return [];
        });
        $first = $this->user();
        $second = $this->user();
        $first->delete();
        $second->delete();
        $labels = [];
        $refuse = $first->id; // the first one's settler now refuses (a withdrawal came pending)

        $output = new \Illuminate\Console\OutputStyle(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput());
        $command = new \App\Console\Commands\DeleteTrashedUsers();
        $command->setOutput($output);
        $gone = $command->sweep([User::withTrashed()->find($first->id), User::withTrashed()->find($second->id)]);

        $this->assertSame(1, $gone, 'the second account went although the first was refused');
        $this->assertNotNull(User::withTrashed()->find($first->id), 'the refused account is kept');
        $this->assertNull(User::withTrashed()->find($second->id), 'and the other one is gone');
        $this->assertSame('sweep', $labels[$second->id], 'the sweep labels its deletes');
    }



    public function test_the_panel_delete_button_still_announces_the_event_to_the_features_once_with_the_roles(): void
    {
        $seen = [];
        \Illuminate\Support\Facades\Event::listen(\App\Events\Admin\AdminUserDeleting::class, function (\App\Events\Admin\AdminUserDeleting $e) use (&$seen) {
            $seen[] = [$e->adminUserId, DB::table('admin_users')->where('id', $e->adminUserId)->exists()];
        });
        $adminId = $this->adminRow();

        \Encore\Admin\Facades\Admin::guard()->setUser($this->panelSuperAdmin());
        (new DeleteUser())->handle(\App\Models\Admin::findOrFail($adminId));

        $this->assertSame([[$adminId, true]], $seen, 'the agency cleanup and the other features hear it before the row goes');
        $this->assertDatabaseMissing('admin_users', ['id' => $adminId, 'deleted_at' => null]);
    }

    public function test_the_rest_route_undoes_every_settler_write_when_a_later_settler_refuses(): void
    {
        $user = $this->user();
        $this->forfeiters->register('af_a', 'bd', function (int $id) use ($user): array {
            User::whereKey($user->id)->update(['name' => 'zeroed']);

            return [['kind' => 'usd', 'unit' => 'usd', 'amount' => 5]];
        });
        $this->forfeiters->register('af_b', 'bd', function (int $id): array {
            throw AccountForfeitRefused::blocked('pending withdrawal');
        });
        $adminId = $this->adminRow();

        $response = $this->restDelete($adminId);

        $this->assertSame('pending withdrawal', $response->json('message'));
        $this->assertSame('balance-100', User::find($user->id)->name, 'the first settler write went with the refusal');
        $this->assertDatabaseHas('admin_users', ['id' => $adminId]);
    }

    public function test_the_app_delete_labels_only_the_user_who_asked_self(): void
    {
        $seen = [];
        $this->forfeiters->register('af_one', 'user', function (int $id, string $actor) use (&$seen): array {
            $seen[$id] = $actor;

            return [];
        });
        $victim = $this->user();
        $me = $this->user();
        \Illuminate\Support\Facades\Event::listen(\App\Events\Users\UserDeleting::class, function ($e) use ($me, $victim) {
            if ($e->userId === $me->id) {
                $victim->delete(); // another account removed while mine goes
            }
        });

        $this->withHeaders(['Authorization' => 'Bearer ' . $me->createToken('api_token')->plainTextToken])->postJson('/api/account/delete', [])->assertOk();

        $this->assertSame('self', $seen[$me->id]);
        $this->assertSame('admin', $seen[$victim->id], 'the other account is not labelled self');
    }
    private function featureSwitch(string $slug, bool $on): void
    {
        FeatureSwitch::useManifests(fn () => [$slug => ['slug' => $slug, 'module' => 'Af' . ucfirst($slug), 'app_switch' => $slug]]);
        DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => $on ? 1 : 0, 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\AppFeatureService::forgetStatus($slug);
    }

    public function test_a_settler_that_needs_the_ledger_call_refuses_the_delete_when_its_owner_is_switched_off(): void
    {
        \App\Support\FeatureCalls::flush();
        $this->featureSwitch('afwallet', false);
        \App\Support\FeatureCalls::register('afwallet.record', 'afwallet', fn (int $id) => true);
        // another feature's settler: it zeroes its balance and records through the wallet's call (never with a default)
        $this->forfeiters->register('af_other', 'user', function (int $id): array {
            User::withTrashed()->whereKey($id)->update(['name' => 'zeroed']);
            \App\Support\FeatureCalls::require('afwallet.record', $id);

            return [];
        });
        $user = $this->user();
        $this->assertSame('default', \App\Support\FeatureCalls::call('afwallet.record', 'default', $user->id), 'the plain call would have answered its default in silence');

        try {
            $user->delete();
            $this->fail('the delete must be refused');
        } catch (AccountForfeitRefused) {
        }
        $fresh = User::withTrashed()->find($user->id);
        $this->assertNull($fresh->deleted_at);
        $this->assertSame('balance-100', $fresh->name, 'the balance was not zeroed without a line');

        $this->featureSwitch('afwallet', true);
        $user->delete();
        $this->assertNotNull(User::withTrashed()->find($user->id)->deleted_at, 'with the owner on, the same settler goes through');
    }

    public function test_require_throws_for_a_name_nobody_registered(): void
    {
        $this->expectException(\App\Support\FeatureCallUnavailable::class);
        \App\Support\FeatureCalls::require('af_nobody.records', 1);
    }

    public function test_a_failing_forfeit_call_of_one_account_does_not_stop_the_rest_of_the_sweep(): void
    {
        \App\Support\FeatureCalls::flush();
        $this->featureSwitch('afwallet', true);
        $first = $this->user();
        $second = $this->user();
        $first->delete();
        $second->delete();
        // the wallet's forfeit call (the sweep's own step before the delete) fails for the first account only
        \App\Support\FeatureCalls::register('wallet.forfeit_account', 'afwallet', function (?int $id) use ($first): void {
            if ($id === $first->id) {
                throw new \RuntimeException('wallet down');
            }
        });
        $command = new \App\Console\Commands\DeleteTrashedUsers();
        $command->setOutput(new \Illuminate\Console\OutputStyle(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput()));

        $gone = $command->sweep([User::withTrashed()->find($first->id), User::withTrashed()->find($second->id)]);

        $this->assertSame(1, $gone);
        $this->assertNotNull(User::withTrashed()->find($first->id), 'the account whose forfeit call failed is kept');
        $this->assertNull(User::withTrashed()->find($second->id), 'the next one still goes');
    }

    public function test_an_error_that_escapes_the_rest_destroy_rolls_the_whole_batch_back_and_leaks_no_transaction(): void
    {
        $user = $this->user();
        $this->forfeiters->register('af_bd', 'bd', function (int $id) use ($user): array {
            User::whereKey($user->id)->update(['name' => 'zeroed']);

            return [];
        });
        $adminId = $this->adminRow();
        // an \Error is not an \Exception: Encore's destroy does not swallow it, it reaches the controller
        \Illuminate\Support\Facades\Event::listen('eloquent.deleting: ' . \Encore\Admin\Auth\Database\Administrator::class, function () {
            throw new \Error('boom');
        });
        $this->actingAs($this->restSuperAdmin(), 'admin');
        $level = DB::transactionLevel();

        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->delete('/admin/auth/users/' . $adminId);

        $this->assertGreaterThanOrEqual(500, $response->getStatusCode());
        $this->assertSame('balance-100', User::find($user->id)->name, 'the settler write was rolled back');
        $this->assertDatabaseHas('admin_users', ['id' => $adminId]);
        $this->assertSame($level, DB::transactionLevel(), 'no transaction is left open');
    }
    public function test_current_names_the_feature_whose_settler_is_running_and_nobody_between_them(): void
    {
        $seen = [];
        foreach (['af_one', 'af_two'] as $feature) {
            $this->forfeiters->register($feature, 'agency', function (int $id) use (&$seen, $feature): array {
                $seen[$feature] = $this->forfeiters->current()['feature'];

                return [];
            });
        }

        $this->forfeiters->run('agency', 9);

        $this->assertSame(['af_one' => 'af_one', 'af_two' => 'af_two'], $seen);
        $this->assertNull($this->forfeiters->current());
    }

    public function test_a_late_settling_opens_a_context_for_an_entity_that_is_gone_and_closes_it(): void
    {
        $gone = [5 => true, 6 => false];
        $this->forfeiters->gone('af_ag', 'agency', fn (int $id): bool => $gone[$id]);

        $inside = $this->forfeiters->late('af_ag', 'agency', 5, fn () => $this->forfeiters->current());

        $this->assertSame(['subject' => 'agency', 'id' => 5, 'actor' => 'late', 'round' => 1, 'feature' => 'af_ag'], $inside);
        $this->assertNull($this->forfeiters->current(), 'closed after');
        $this->assertNull($this->forfeiters->deletingUser(5), 'an agency is not a user being deleted');
    }

    public function test_a_late_settling_refuses_a_live_entity_a_feature_with_no_checker_and_another_features_checker(): void
    {
        $this->forfeiters->gone('af_ag', 'agency', fn (int $id): bool => $id === 5);

        foreach ([
            'live entity' => fn () => $this->forfeiters->late('af_ag', 'agency', 6, fn () => 1),
            'no checker for the subject' => fn () => $this->forfeiters->late('af_ag', 'bd', 5, fn () => 1),
            'another feature has no checker' => fn () => $this->forfeiters->late('af_other', 'agency', 5, fn () => 1),
            'a live user' => fn () => $this->forfeiters->late('af_ag', 'user', $this->user()->id, fn () => 1),
        ] as $name => $open) {
            try {
                $open();
                $this->fail("must refuse: {$name}");
            } catch (\LogicException) {
            }
            $this->assertNull($this->forfeiters->current(), "{$name}: nothing stays open");
        }
    }

    public function test_a_late_settling_of_a_deleted_user_takes_its_own_round_and_rolls_back_when_it_fails(): void
    {
        $user = $this->user();
        $user->delete();
        $rounds = [];
        $this->forfeiters->late('af_w', 'user', $user->id, function () use (&$rounds) {
            $rounds[] = $this->forfeiters->current()['round'];
        });
        $this->forfeiters->late('af_w', 'user', $user->id, function () use (&$rounds) {
            $rounds[] = $this->forfeiters->current()['round'];
        });
        $this->assertSame([2, 3], $rounds, 'the delete was round 1; each late settling is a round of its own');

        try {
            $this->forfeiters->late('af_w', 'user', $user->id, function () use ($user) {
                User::withTrashed()->whereKey($user->id)->update(['name' => 'written']);
                throw new \RuntimeException('down');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame('balance-100', User::withTrashed()->find($user->id)->name, 'the late settling is one transaction');
        $this->assertNull($this->forfeiters->current(), 'closed even when it threw');
    }

    public function test_the_same_entity_settled_inside_its_own_run_runs_the_settlers_once(): void
    {
        $runs = 0;
        $again = null;
        $this->forfeiters->register('af_bd', 'bd', function (int $id) use (&$runs, &$again): array {
            $runs++;
            $again = $this->forfeiters->run('bd', $id); // the BD's delete and the panel account's delete both ask

            return [['kind' => 'usd', 'unit' => 'usd', 'amount' => 5]];
        });
        $this->forfeiters->register('af_ag', 'agency', function (int $id) use (&$runs): array {
            $runs += 100;

            return [];
        });

        $done = $this->forfeiters->run('bd', 7);

        $this->assertSame(1, $runs, 'the settlers ran once');
        $this->assertSame([], $again, 'the inner ask is a no-op');
        $this->assertCount(1, $done);
        $this->forfeiters->run('agency', 7); // another subject with the same number is another entity
        $this->assertSame(101, $runs);
    }

    public function test_a_bd_panel_account_deleted_through_the_button_settles_once_even_when_its_settler_asks_again(): void
    {
        $runs = 0;
        $this->forfeiters->register('af_bd', 'bd', function (int $id) use (&$runs): array {
            $runs++;
            $this->forfeiters->run('bd', $id);

            return [];
        });
        $adminId = $this->adminRow();

        \Encore\Admin\Facades\Admin::guard()->setUser($this->panelSuperAdmin());
        (new DeleteUser())->handle(\App\Models\Admin::findOrFail($adminId));

        $this->assertSame(1, $runs);
    }
    public function test_a_checker_is_never_written_over_another(): void
    {
        $this->forfeiters->gone('af_ag', 'agency', fn (int $id): bool => true);

        $this->expectException(\LogicException::class);
        $this->forfeiters->gone('af_ag', 'agency', fn (int $id): bool => true);
    }

    public function test_the_same_feature_may_register_a_checker_for_another_subject(): void
    {
        $this->forfeiters->gone('af_ag', 'agency', fn (int $id): bool => true);
        $this->forfeiters->gone('af_ag', 'bd', fn (int $id): bool => true);
        $this->assertTrue(true);
    }

    /** Modules/ goes too when the probe was all there was: the base alone has no such folder, and the tests that run next read one as "the features are here" */
    private function removeTheProbe(string $file): void
    {
        @unlink($file);
        @rmdir(dirname($file));
        @rmdir(base_path('Modules')); // only an empty folder goes
    }

    /** a class of module "ZzProbe" (feature zzprobe), written for the test and removed after, that acts through the registry with the feature it is told */
    private function moduleCodeActing(string $feature, string $how): void
    {
        $dir = base_path('Modules/ZzProbe');
        $class = 'ProbeX' . bin2hex(random_bytes(4));
        @mkdir($dir, 0777, true);
        $file = $dir . '/' . $class . '.php';
        $source = <<<'PHP'
<?php
namespace Modules\ZzProbe;
final class CLASSNAME
{
    public static function go(\App\Support\Account\AccountForfeiters $f, string $how, string $feature)
    {
        return match ($how) {
            'register' => $f->register($feature, 'agency', fn (): array => []),
            'gone' => $f->gone($feature, 'agency', fn (): bool => true),
            'late' => $f->late($feature, 'agency', 1, fn () => 'opened'),
            'late_call_user_func' => call_user_func([$f, 'late'], $feature, 'agency', 1, fn () => 'opened'),
            'late_call_user_func_array' => call_user_func_array([$f, 'late'], [$feature, 'agency', 1, fn () => 'opened']),
            'register_call_user_func' => call_user_func([$f, 'register'], $feature, 'agency', fn (): array => []),
            'gone_array_map' => array_map([$f, 'gone'], [$feature], ['agency'], [fn (): bool => true]),
        };
    }
}
PHP;
        file_put_contents($file, str_replace('CLASSNAME', $class, $source));
        try {
            require_once $file;
            FeatureSwitch::useManifests(fn () => ['zzprobe' => ['slug' => 'zzprobe', 'module' => 'ZzProbe', 'app_switch' => 'zzprobe']]);
            $probe = 'Modules\\ZzProbe\\' . $class;
            $probe::go($this->forfeiters, $how, $feature);
        } finally {
            $this->removeTheProbe($file);
        }
    }

    public function test_code_of_one_module_cannot_register_settle_or_open_late_for_another_feature(): void
    {
        $this->forfeiters->gone('zzother', 'agency', fn (int $id): bool => true); // the base (no owner) may act for any feature

        foreach (['register', 'gone', 'late', 'late_call_user_func', 'late_call_user_func_array', 'register_call_user_func', 'gone_array_map'] as $how) {
            try {
                $this->moduleCodeActing('zzother', $how);
                $this->fail("a module acting for another feature must be refused: {$how}");
            } catch (\LogicException $e) {
                $this->assertStringContainsString("feature 'zzprobe' cannot act for feature 'zzother'", $e->getMessage(), $how);
            }
        }
    }

    public function test_code_of_a_module_acts_for_its_own_feature(): void
    {
        $this->moduleCodeActing('zzprobe', 'register');
        $this->moduleCodeActing('zzprobe', 'gone');
        // the checker was registered by the module's own code: a late settling for its own feature opens
        $this->moduleCodeActing('zzprobe', 'late');
        $this->moduleCodeActing('zzprobe', 'late_call_user_func_array'); // reaching the registry through an internal function is no way round, and no obstacle for its own feature
        $this->assertNull($this->forfeiters->current(), 'and closes');
    }

    public function test_with_an_empty_or_failed_feature_map_nobody_may_act_for_a_feature(): void
    {
        foreach (['empty' => fn () => [], 'failed' => function () {
            throw new \RuntimeException('registry down');
        }] as $name => $manifests) {
            FeatureSwitch::useManifests($manifests);
            foreach ([
                'register' => fn () => $this->forfeiters->register('af_one', 'user', fn (int $id): array => []),
                'gone' => fn () => $this->forfeiters->gone('af_one', 'agency', fn (int $id): bool => true),
                'late' => fn () => $this->forfeiters->late('af_one', 'agency', 1, fn () => 1),
            ] as $call => $act) {
                try {
                    $act();
                    $this->fail("{$name} map: {$call} must be refused");
                } catch (\LogicException $e) {
                    $this->assertStringContainsString('map of the features is empty', $e->getMessage(), "{$name} map: {$call}");
                }
            }
        }
    }

    public function test_code_of_a_module_folder_the_map_does_not_know_is_refused(): void
    {
        // the map knows another module only: the probe's folder (ZzProbe) has no owner in it, and it is not the base's code either
        FeatureSwitch::useManifests(fn () => ['zzother' => ['slug' => 'zzother', 'module' => 'ZzOther', 'app_switch' => 'zzother']]);
        $dir = base_path('Modules/ZzProbe');
        $class = 'ProbeY' . bin2hex(random_bytes(4));
        @mkdir($dir, 0777, true);
        $file = $dir . '/' . $class . '.php';
        file_put_contents($file, str_replace('CLASSNAME', $class, "<?php\nnamespace Modules\ZzProbe;\nfinal class CLASSNAME\n{\n    public static function go(\App\Support\Account\AccountForfeiters \$f)\n    {\n        \$f->register('anything', 'agency', fn (): array => []);\n    }\n}\n"));
        try {
            require_once $file;
            $probe = 'Modules\\ZzProbe\\' . $class;
            $this->expectException(\LogicException::class);
            $this->expectExceptionMessage('does not know');
            $probe::go($this->forfeiters);
        } finally {
            $this->removeTheProbe($file);
        }
    }
    public function test_a_late_settling_reads_gone_after_the_row_is_locked_and_a_live_user_leaves_the_round_untouched(): void
    {
        $gone = $this->user();
        $gone->delete();
        $live = $this->user();
        $round = (int) DB::table('users')->where('id', $live->id)->value('forfeit_round');

        DB::enableQueryLog();
        $this->forfeiters->late('af_w', 'user', $gone->id, fn () => 1);
        $sql = array_map(fn ($q) => $q['query'], DB::getQueryLog());
        DB::disableQueryLog();

        $update = null;
        $read = null;
        foreach ($sql as $i => $q) {
            if ($update === null && str_contains($q, 'update `users` set `forfeit_round`')) {
                $update = $i;
            }
            if ($read === null && str_contains($q, '`deleted_at`') && str_contains($q, 'for update')) {
                $read = $i;
            }
        }
        $this->assertNotNull($update);
        $this->assertNotNull($read, 'gone is read with a locking read');
        $this->assertLessThan($read, $update, 'the row is locked (the round) BEFORE gone is read');

        try {
            $this->forfeiters->late('af_w', 'user', $live->id, fn () => 1);
            $this->fail('a live user: refused');
        } catch (\LogicException) {
        }
        $this->assertSame($round, (int) DB::table('users')->where('id', $live->id)->value('forfeit_round'), 'the refusal rolled the round back');
    }
    public function test_only_known_subjects_register(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->forfeiters->register('af_one', 'planet', fn (int $id): array => []);
    }
}
