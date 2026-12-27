<?php

namespace Modules\AgencyApp\Tests\Feature\Roles;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Support\Roles\UserRoles;
use Tests\TestCase;

/**
 * Owner 11-14: a host, a host agency's owner, a charge agency's owner and a BD are separate roles, each read where it is true; one user may
 * hold several. users.type_user is a label of them (UserRoles::legacyTypeUser) written by UserRoles::sync alone, and `user_types` is each
 * role, not a ladder on the label. Every fixture writes the columns raw (no observer): the roles are read from the rows, whatever the label.
 */
final class UserRolesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(array $columns = []): int
    {
        $id = (int) User::factory()->create()->id;
        DB::table('users')->where('id', $id)->update($columns + ['agency_id' => 0, 'is_host' => 0, 'type_user' => 0, 'is_bd' => 0]);

        return $id;
    }

    private function agency(int $owner, int $type = 1, bool $deleted = false): int
    {
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-ROLES-' . uniqid(), 'type' => $type, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0,
            'created_at' => now(), 'updated_at' => now(), 'deleted_at' => $deleted ? now() : null,
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    /** @return array{0: list<string>, 1: int, 2: list<int>} names, label, user_types */
    private function read(int $id): array
    {
        $roles = UserRoles::of($id);

        return [$roles->names(), $roles->legacyTypeUser(), $roles->legacyUserTypes()];
    }

    public function test_a_host_is_a_member_of_an_agency_whatever_his_label(): void
    {
        $agency = $this->agency($this->user());
        $host = $this->user(['agency_id' => $agency, 'type_user' => 0]);

        $this->assertSame([['host'], 1, [1]], $this->read($host));
    }

    public function test_a_host_who_owns_a_charge_agency_holds_both_and_is_labelled_a_host(): void
    {
        $agency = $this->agency($this->user());
        $host = $this->user(['agency_id' => $agency, 'type_user' => 1]);
        $this->agency($host, 2);

        $this->assertSame([['host', 'charge_agency_owner'], 1, [1, 3]], $this->read($host));
    }

    public function test_a_charge_agency_owner_who_is_no_host(): void
    {
        $owner = $this->user(['type_user' => 2]);
        $this->agency($owner, 2);

        $this->assertSame([['charge_agency_owner'], 3, [3]], $this->read($owner));
    }

    public function test_a_host_agency_owner_is_a_host_in_his_own_agency(): void
    {
        $owner = $this->user();
        $agency = $this->agency($owner);
        DB::table('users')->where('id', $owner)->update(['agency_id' => $agency]);

        $this->assertSame([['host', 'host_agency_owner'], 2, [1, 2]], $this->read($owner));
    }

    public function test_an_owner_of_both_agencies_is_labelled_4(): void
    {
        $owner = $this->user();
        $agency = $this->agency($owner);
        $this->agency($owner, 2);
        DB::table('users')->where('id', $owner)->update(['agency_id' => $agency]);

        $this->assertSame([['host', 'host_agency_owner', 'charge_agency_owner'], 4, [1, 2, 3]], $this->read($owner));
    }

    public function test_a_bd_who_is_a_host(): void
    {
        $agency = $this->agency($this->user());
        $bd = $this->user(['agency_id' => $agency, 'is_bd' => 1]);

        $this->assertSame([['host', 'bd'], 1, [1, 4]], $this->read($bd));
    }

    public function test_a_stored_label_is_no_role(): void
    {
        // the old ladder made a stored 3 and a stored 5 "host" and "host agent" ([1, 2])
        $three = $this->user(['type_user' => 3]);
        $five = $this->user(['type_user' => 5]);
        $two = $this->user(['type_user' => 2]);

        $this->assertSame([[], 0, [0]], $this->read($three), 'a 3 with no charge agency is nothing');
        $this->assertSame([[], 5, [0]], $this->read($five), 'a stored 5 stays as a label and is no role');
        $this->assertSame([[], 0, [0]], $this->read($two), 'a 2 with no host agency is nothing');
        $this->assertSame([0], User::query()->findOrFail($five)->user_types, 'the published apps\' key reads the roles');
        $charge = app(\Modules\AgencyApp\Services\Agencies\ChargeAgents::class);
        $this->assertFalse($charge->isChargeAgent(User::query()->findOrFail($three)), 'a stored 3 with no charge agency is no charge agent');
        $this->assertSame(1, $charge->exclude(User::query()->whereKey($three))->count(), 'and is not left out with them');
    }

    public function test_a_deleted_agency_is_owned_by_nobody(): void
    {
        $owner = $this->user();
        $this->agency($owner, 1, true);
        $this->agency($owner, 2, true);

        $this->assertSame([[], 0, [0]], $this->read($owner));
    }

    public function test_many_users_cost_two_statements_and_answer_what_one_does(): void
    {
        $owner = $this->user();
        $agency = $this->agency($owner);
        DB::table('users')->where('id', $owner)->update(['agency_id' => $agency]);
        $host = $this->user(['agency_id' => $agency]);
        $charge = $this->user();
        $this->agency($charge, 2);
        $ids = [$owner, $host, $charge];
        $one = array_map(fn ($id) => UserRoles::of($id)->names(), $ids);

        $statements = 0;
        DB::listen(function () use (&$statements) {
            $statements++;
        });
        $many = UserRoles::forIds([...$ids, 0, 999999999]);

        $this->assertSame(2, $statements);
        $this->assertSame($ids, array_keys($many), 'unknown ids are left out');
        $this->assertSame($one, array_map(fn ($id) => $many[$id]->names(), $ids));
    }

    public function test_the_model_answer_matches_the_rows(): void
    {
        $owner = $this->user();
        $agency = $this->agency($owner);
        $this->agency($owner, 2);
        DB::table('users')->where('id', $owner)->update(['agency_id' => $agency, 'is_bd' => 1]);

        $model = User::query()->with(['ownAgency', 'shippingAgency'])->findOrFail($owner);

        $this->assertSame(UserRoles::of($owner)->names(), UserRoles::ofModel($model)->names());
        $this->assertSame(['host', 'host_agency_owner', 'charge_agency_owner', 'bd'], $model->role_names);
    }

    public function test_sync_writes_the_label_and_is_host_from_the_roles(): void
    {
        $agency = $this->agency($this->user());
        $stale = $this->user(['agency_id' => $agency, 'type_user' => 0, 'is_host' => 0]);
        $right = $this->user(['agency_id' => $agency, 'type_user' => 1, 'is_host' => 1]);
        $charge = $this->user(['type_user' => 2, 'is_host' => 1]);
        $this->agency($charge, 2);

        UserRoles::sync([$stale, $right, $charge]);

        $this->assertSame(['1', '1'], array_values(array_map('strval', (array) DB::table('users')->where('id', $stale)->first(['type_user', 'is_host']))));
        $this->assertSame(['3', '0'], array_values(array_map('strval', (array) DB::table('users')->where('id', $charge)->first(['type_user', 'is_host']))));
        $this->assertSame(['1', '1'], array_values(array_map('strval', (array) DB::table('users')->where('id', $right)->first(['type_user', 'is_host']))));
    }

    public function test_sync_keeps_a_stored_5(): void
    {
        $five = $this->user(['type_user' => 5]);

        UserRoles::sync([$five]);

        $this->assertSame(5, (int) DB::table('users')->where('id', $five)->value('type_user'));
    }

    public function test_sync_model_leaves_nothing_dirty(): void
    {
        $agency = $this->agency($this->user());
        $id = $this->user(['agency_id' => $agency, 'type_user' => 0]);
        $user = User::query()->findOrFail($id);

        UserRoles::syncModel($user);

        $this->assertSame(1, (int) $user->type_user);
        $this->assertFalse($user->isDirty('type_user'));
    }
}
