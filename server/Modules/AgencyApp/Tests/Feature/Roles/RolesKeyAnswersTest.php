<?php

namespace Modules\AgencyApp\Tests\Feature\Roles;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The `roles` key (owner 11-14: separate roles, by name) is what the apps read instead of the numbers: my-data carries it, and a list of
 * users asks it from UserPayload by that key, preloaded for the page (no statement for each user). Omar 11-15: either could be dropped and
 * no test saw it.
 */
final class RolesKeyAnswersTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // a host in the host agency he owns, who owns a charge agency too
        $this->user = User::factory()->create(\App\Support\Identity\UserNumber::hasUid() ? ['uid' => (string) random_int(10000000, 99999999)] : []);
        Schema::disableForeignKeyConstraints();
        $agency = fn (int $type) => (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-ROLES-KEY-' . uniqid(), 'type' => $type, 'country_id' => 0, 'app_owner_id' => $this->user->id, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $host = $agency(1);
        $agency(2);
        Schema::enableForeignKeyConstraints();
        DB::table('users')->where('id', $this->user->id)->update(['agency_id' => $host, 'is_host' => 1, 'type_user' => 4, 'is_bd' => 0]);
        $this->user = $this->user->fresh();
    }

    private const ROLES = ['host', 'host_agency_owner', 'charge_agency_owner'];

    public function test_my_data_carries_the_roles_by_name(): void
    {
        $data = $this->withHeaders(['Authorization' => 'Bearer ' . $this->user->createToken('api_token')->plainTextToken])
            ->getJson('/api/my-data')->assertOk()->json('data');

        $this->assertArrayHasKey('roles', $data, 'my-data has no `roles`');
        $this->assertSame(self::ROLES, $data['roles']);
    }

    public function test_a_list_reads_the_roles_from_user_payload_preloaded_for_the_page(): void
    {
        $this->assertTrue(UserPayload::has('roles'), 'the agencies register no `roles` key');

        $users = UserPayload::preload(User::query()->whereKey($this->user->id), 'roles')->get();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $roles = UserPayload::value(null, 'roles', $users->first(), 'absent');
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $this->assertSame(self::ROLES, $roles);
        $this->assertSame([], $queries, 'the preloaded page reads nothing more: ' . implode("\n", $queries));
    }
}
