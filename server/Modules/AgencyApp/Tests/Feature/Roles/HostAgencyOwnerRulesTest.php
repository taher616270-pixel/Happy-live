<?php

namespace Modules\AgencyApp\Tests\Feature\Roles;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Actions\KickOfAgencyAction;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Services\Domain\AgencyService;
use Modules\AgencyApp\Support\Agencies\AgencyMembership;
use Modules\AgencyApp\Support\Roles\AgencyMembershipRefused;
use Tests\TestCase;

/**
 * The owner's answer of 11-14: "he is a host in it, compulsory; and if he is a host in any other agency he cannot create an agency at all".
 *  - The owner of a live host agency is a host in it: the membership (move, kick, leave), the app's join and leave requests and the panel's
 *    kick refuse him, and nothing is written.
 *  - A host in another agency may not own one: the app's agency request and any write of a host agency for him (a new agency, a new
 *    owner) are refused, and he is not moved.
 *  - A host who owns a charge agency is a host like any other.
 */
final class HostAgencyOwnerRulesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // the panel's kick takes a host out only inside the reach of the account that presses it (agencies 1.7.77, Mariam 11-16): a platform employee reaches every agency,
        // so what these tests ask of the kick is the owner rule, not the reach (the reach has its own tests: MariamLeaveAttackTest)
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-hao-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA HAO', 'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(\App\Models\Admin::findOrFail($adminId), 'admin');
    }

    private function user(array $columns = []): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update($columns + ['agency_id' => 0, 'is_host' => 0, 'type_user' => 0, 'is_bd' => 0]);

        return $user->fresh();
    }

    private function agency(int $owner, int $type = 1): int
    {
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-RULES-' . uniqid(), 'type' => $type, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    /** an owner in his own host agency, as every owner is on the servers (roles counts 11-14, Q4) */
    private function owner(): array
    {
        $owner = $this->user();
        $agency = $this->agency($owner->id);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agency, 'is_host' => 1, 'type_user' => 2]);

        return [$owner->fresh(), $agency];
    }

    private function agencyOf(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('agency_id');
    }

    private function assertRefused(string $key, callable $door, string $why): void
    {
        try {
            $door();
            $this->fail($why);
        } catch (AgencyMembershipRefused $refused) {
            $this->assertSame(__($key), $refused->getMessage());
        }
    }

    public function test_the_owner_is_not_taken_out_of_his_agency_by_any_membership_door(): void
    {
        [$owner, $agency] = $this->owner();
        $elsewhere = $this->agency($this->user()->id);
        $membership = app(AgencyMembership::class);

        $this->assertRefused('agencyapp::api.owner_stays_host_in_his_agency', fn () => $membership->kickUserFromAgency($owner), 'kicked out of his own agency');
        $this->assertRefused('agencyapp::api.owner_stays_host_in_his_agency', fn () => $membership->changeUserAgency($owner, 0, 0), 'moved to no agency');
        $this->assertRefused('agencyapp::api.owner_stays_host_in_his_agency', fn () => $membership->changeUserAgency($owner, $elsewhere, 1), 'moved to another agency');

        $this->assertSame($agency, $this->agencyOf($owner), 'he is still a host in his own agency');
        $this->assertSame(2, (int) DB::table('users')->where('id', $owner->id)->value('type_user'));
    }

    public function test_the_owner_asks_to_leave_or_to_join_another_agency_and_is_told_at_once(): void
    {
        [$owner, $agency] = $this->owner();
        $other = $this->agency($this->user()->id);
        $service = app(AgencyService::class);

        $this->assertRefused('agencyapp::api.owner_stays_host_in_his_agency', fn () => $service->leaveAgency($owner->id, Agency::query()->findOrFail($agency)), 'a leave request was written');
        $this->assertRefused('agencyapp::api.owner_stays_host_in_his_agency', fn () => $service->joinAgency($owner, new Request(['agency_id' => $other])), 'a join request was written');

        $this->assertSame(0, DB::table('leave_agency_requests')->where('user_id', $owner->id)->count());
        $this->assertSame(0, DB::table('agency_join_requests')->where('user_id', $owner->id)->count());
    }

    public function test_the_panels_kick_answers_the_rule_and_keeps_him(): void
    {
        [$owner, $agency] = $this->owner();

        try {
            (new KickOfAgencyAction())->handle($owner, new Request());
            $this->fail('the owner was kicked');
        } catch (ValidationException $e) {
            $this->assertSame([__('agencyapp::api.owner_stays_host_in_his_agency')], $e->errors()['error']);
        }
        $this->assertSame($agency, $this->agencyOf($owner));
    }

    public function test_a_host_who_owns_a_charge_agency_is_a_host_like_any_other(): void
    {
        $agency = $this->agency($this->user()->id);
        $host = $this->user(['agency_id' => $agency, 'is_host' => 1, 'type_user' => 1]);
        $this->agency($host->id, 2);

        (new KickOfAgencyAction())->handle($host, new Request());

        $this->assertSame([0, 3, 0], array_map('intval', array_values((array) DB::table('users')->where('id', $host->id)->first(['agency_id', 'type_user', 'is_host']))), 'out of the agency, labelled a charge agency owner');
    }

    public function test_a_member_moved_between_agencies_keeps_his_label_and_a_former_owner_stays_a_host(): void
    {
        [$owner, $agency] = $this->owner();
        $next = $this->user();
        $model = Agency::query()->findOrFail($agency);

        // the ownership moves to a member of the same agency: the former owner stays a host (owner 2026-09-01), labelled a host now
        DB::table('users')->where('id', $next->id)->update(['agency_id' => $agency, 'is_host' => 1, 'type_user' => 1]);
        $model->app_owner_id = $next->id;
        $model->save();

        $this->assertSame([$agency, 1], [$this->agencyOf($owner), (int) DB::table('users')->where('id', $owner->id)->value('type_user')]);
        $this->assertSame([$agency, 2], [$this->agencyOf($next), (int) DB::table('users')->where('id', $next->id)->value('type_user')]);
    }

    public function test_a_host_in_another_agency_cannot_ask_for_an_agency(): void
    {
        $agency = $this->agency($this->user()->id);
        $host = $this->user(['agency_id' => $agency, 'is_host' => 1, 'type_user' => 1]);
        $request = new Request(['name' => 'QA-REQ', 'phone' => '123']);
        $request->setUserResolver(fn () => $host);
        $before = DB::table('agencies')->count();
        // refused at the request itself, before any file or row: the agency's model is never saved (its observer's backstop is not what answers)
        $saving = false;
        \Illuminate\Support\Facades\Event::listen('eloquent.saving: ' . Agency::class, function () use (&$saving) {
            $saving = true;
        });

        $this->assertRefused('agencyapp::api.host_in_another_agency_cannot_own', fn () => app(AgencyService::class)->create($host->id, $request), 'an agency was asked for');

        $this->assertFalse($saving, 'the request went as far as writing the agency');
        $this->assertSame($before, DB::table('agencies')->count());
        $this->assertSame($agency, $this->agencyOf($host), 'he is not moved');
    }

    public function test_no_host_agency_is_written_for_a_host_in_another_agency(): void
    {
        $agency = $this->agency($this->user()->id);
        $host = $this->user(['agency_id' => $agency, 'is_host' => 1, 'type_user' => 1]);
        $vacant = Agency::query()->findOrFail($this->agency(0));
        DB::table('agencies')->where('id', $vacant->id)->update(['app_owner_id' => null]);
        $vacant->refresh();

        $this->assertRefused('agencyapp::api.host_in_another_agency_cannot_own', function () use ($host) {
            (new Agency())->forceFill(['name' => 'QA-NEW-' . uniqid(), 'type' => 1, 'app_owner_id' => $host->id, 'phone' => '1', 'phone_code' => '+20', 'status' => 1, 'country_id' => null])->save();
        }, 'a new agency was written for him');
        $this->assertRefused('agencyapp::api.host_in_another_agency_cannot_own', function () use ($vacant, $host) {
            $vacant->app_owner_id = $host->id;
            $vacant->save();
        }, 'he was made an owner');

        $this->assertSame(0, DB::table('agencies')->where('app_owner_id', $host->id)->count());
        $this->assertSame($agency, $this->agencyOf($host));
    }

    public function test_a_user_in_no_agency_gets_his_agency_and_is_a_host_in_it(): void
    {
        $user = $this->user();

        $agency = new Agency();
        $agency->forceFill(['name' => 'QA-NEW-' . uniqid(), 'type' => 1, 'app_owner_id' => $user->id, 'phone' => '1', 'phone_code' => '+20', 'status' => 1, 'country_id' => null])->save();

        $this->assertSame([(int) $agency->id, 2, 1], array_map('intval', array_values((array) DB::table('users')->where('id', $user->id)->first(['agency_id', 'type_user', 'is_host']))));
    }

    /**
     * Adam 11-14 (M25): anyone still pointing at the agency once it is deleted (the membership left him: a member who joined while it was
     * kicked out) is in no agency after, and his label follows: agency_id 0, is_host 0, type_user from his roles.
     */
    public function test_a_member_still_pointing_at_a_deleted_agency_is_taken_out_and_labelled(): void
    {
        [$owner, $agency] = $this->owner();
        $left = $this->user(['agency_id' => $agency, 'is_host' => 1, 'type_user' => 1]);
        $this->agency($left->id, 2);
        $real = app(AgencyMembership::class);
        // the membership's kick of every member leaves this one where he is (the only way to reach what the observer does after it)
        app()->instance(AgencyMembership::class, new class ($real) implements AgencyMembership {
            public function __construct(private AgencyMembership $real)
            {
            }

            public function changeUserAgency(User &$user, ?int $newAgencyId, ?int $newUserType = null): void
            {
                $this->real->changeUserAgency($user, $newAgencyId, $newUserType);
            }

            public function kickUserFromAgency(User &$user, int|bool $isApp = 0, int|string|null $agencyId = null): void
            {
                $this->real->kickUserFromAgency($user, $isApp, $agencyId);
            }

            public function kickOfAllUsersFromAgency(object $agency): void
            {
            }

            public function isOwnerOfAgency(User $user): bool
            {
                return $this->real->isOwnerOfAgency($user);
            }
        });

        Agency::query()->findOrFail($agency)->delete();

        $this->assertSame([0, 0, 3], array_map('intval', array_values((array) DB::table('users')->where('id', $left->id)->first(['agency_id', 'is_host', 'type_user']))), 'out, no host, labelled the charge agency owner he is');
        $this->assertSame(0, (int) DB::table('users')->where('id', $owner->id)->value('agency_id'));
    }

    public function test_the_deletion_takes_the_owner_out_and_labels_follow(): void
    {
        [$owner, $agency] = $this->owner();
        $this->agency($owner->id, 2);
        DB::table('users')->where('id', $owner->id)->update(['type_user' => 4]);

        Agency::query()->findOrFail($agency)->delete();

        $this->assertSame([0, 3, 0], array_map('intval', array_values((array) DB::table('users')->where('id', $owner->id)->first(['agency_id', 'type_user', 'is_host']))), 'out, and his charge agency is what is left');
    }
}
