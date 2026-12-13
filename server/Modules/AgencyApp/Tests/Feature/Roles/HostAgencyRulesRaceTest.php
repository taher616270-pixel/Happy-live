<?php

namespace Modules\AgencyApp\Tests\Feature\Roles;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Adam 11-14: a host agency written for a user and that user's move into another agency, at once, from two connections (Omar 11-15: the
 * app's acceptance of an invitation is such a move too, raced against another acceptance and against his own agency). Whichever comes
 * first, the other is refused: the rules read the user's row and his agencies with locking reads (UserRoles::forIds locked), so the second
 * waits for the first and then sees it, never an older snapshot. Before, the second read plainly: the user ended up owning an agency while
 * a host in another one. Two real processes, met where it matters (the first holds the user's row until the second waits for it, seen by
 * the database).
 *
 * A committing class: the fixtures are committed for the other process; tearDown takes them back.
 */
final class HostAgencyRulesRaceTest extends TestCase
{
    private const WORKER = 'Modules/AgencyApp/Tests/Support/host_transfer_race_worker.php';

    private int $user = 0;

    /** @var list<int> */
    private array $users = [];

    private int $elsewhere = 0;

    protected function setUp(): void
    {
        parent::setUp();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Cache::flush();
        $owner = (int) User::factory()->create(['agency_id' => 0, 'type_user' => 0])->id;
        $this->users[] = $owner;
        Schema::disableForeignKeyConstraints();
        $this->elsewhere = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-RACE-ELSE-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        DB::table('users')->where('id', $owner)->update(['agency_id' => $this->elsewhere, 'is_host' => 1, 'type_user' => 2]);
        $this->user = (int) User::factory()->create(['agency_id' => 0, 'is_host' => 0, 'type_user' => 0])->id;
        $this->users[] = $this->user;
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $agencies = DB::table('agencies')->whereIn('app_owner_id', $this->users)->pluck('id')->all();
        DB::table('users_joined_agencies')->whereIn('user_id', $this->users)->delete();
        foreach (['user_target_earnings' => 'user_id', 'monthly_diamond_receives' => 'user_id'] as $table => $column) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereIn($column, $this->users)->delete();
            }
        }
        DB::table('users')->whereIn('id', $this->users)->delete();
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->whereIn('id', $agencies)->delete();
        Schema::enableForeignKeyConstraints();
        Cache::flush();
        parent::tearDown();
    }

    private function race(array $first, array $second): array
    {
        $round = \Tests\Support\TwoProcessRace::run(base_path(self::WORKER), $first, $second, 1, ['ready' => true, 'timeout' => 90])[0];

        return [trim((string) $round['a']['out']) ?: trim((string) $round['a']['stderr']), trim((string) $round['b']['out']) ?: trim((string) $round['b']['stderr'])];
    }

    private function owned(): int
    {
        return (int) DB::table('agencies')->where('app_owner_id', $this->user)->where('type', 1)->whereNull('deleted_at')->value('id');
    }

    public function test_the_agency_first_then_the_move_elsewhere_is_refused(): void
    {
        [$create, $move] = $this->race(
            ['own-agency', (string) $this->user, '--hold-at=users', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['move', (string) $this->user, (string) $this->elsewhere, '--start={barrier}.held', '--me={barrier}.b'],
        );

        $this->assertSame('DONE', $create, 'the agency was written');
        $this->assertStringStartsWith('EXC Modules\AgencyApp\Support\Roles\AgencyMembershipRefused ' . __('agencyapp::api.owner_stays_host_in_his_agency'), $move);
        $this->assertGreaterThan(0, $this->owned());
        $this->assertSame($this->owned(), (int) DB::table('users')->where('id', $this->user)->value('agency_id'), 'a host in his own agency, not elsewhere');
    }

    public function test_the_move_first_then_the_agency_is_refused(): void
    {
        [$move, $create] = $this->race(
            ['move', (string) $this->user, (string) $this->elsewhere, '--hold-at=users', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['own-agency', (string) $this->user, '--start={barrier}.held', '--me={barrier}.b'],
        );

        $this->assertSame('DONE', $move, 'he moved');
        $this->assertStringStartsWith('EXC Modules\AgencyApp\Support\Roles\AgencyMembershipRefused ' . __('agencyapp::api.host_in_another_agency_cannot_own'), $create);
        $this->assertSame(0, $this->owned(), 'no agency for a host of another agency');
        $this->assertSame($this->elsewhere, (int) DB::table('users')->where('id', $this->user)->value('agency_id'));
    }

    /** another host agency, its owner committed with it (taken back by tearDown) */
    private function anotherAgency(): int
    {
        $owner = (int) User::factory()->create(['agency_id' => 0, 'type_user' => 0])->id;
        $this->users[] = $owner;
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-RACE-INV-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        DB::table('users')->where('id', $owner)->update(['agency_id' => $id, 'is_host' => 1, 'type_user' => 2]);

        return $id;
    }

    /** that agency's open invitation to the user */
    private function invitation(int $agencyId): int
    {
        $inviter = (int) DB::table('agencies')->where('id', $agencyId)->value('app_owner_id');

        return (int) DB::table('agency_host_invites')->insertGetId([
            'user_invite_id' => $inviter, 'agency_id' => $agencyId, 'user_id' => $this->user, 'status' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function agencyIdOfTheUser(): int
    {
        return (int) DB::table('users')->where('id', $this->user)->value('agency_id');
    }

    /**
     * Omar 11-15: two invitations accepted at once. The first holds the user's row; the second waits for it, then reads him in an agency and
     * is refused: he is a host in one agency, and one history row is open.
     */
    public function test_two_invitations_accepted_at_once_put_him_in_one_agency(): void
    {
        $first = $this->invitation($this->elsewhere);
        $other = $this->anotherAgency();
        $second = $this->invitation($other);

        [$a, $b] = $this->race(
            ['accept', (string) $this->user, (string) $first, '--hold-at=users', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['accept', (string) $this->user, (string) $second, '--start={barrier}.held', '--me={barrier}.b'],
        );

        $this->assertSame('DONE', $a, 'the first acceptance');
        $this->assertStringStartsWith('EXC Exception ' . __('agencyapp::api.user_already_in_agency'), $b);
        $this->assertSame($this->elsewhere, $this->agencyIdOfTheUser(), 'a host in the first agency only');
        $this->assertSame([$this->elsewhere], DB::table('users_joined_agencies')->where('user_id', $this->user)->whereNull('leave_date')->pluck('agency_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([1, 0], [(int) DB::table('agency_host_invites')->where('id', $first)->value('status'), (int) DB::table('agency_host_invites')->where('id', $second)->value('status')], 'the second invitation stays open');
    }

    /** a host agency written for him while he accepts an invitation: he ends in his own agency only */
    public function test_his_own_agency_first_then_the_acceptance_is_refused(): void
    {
        $invite = $this->invitation($this->elsewhere);

        [$create, $accept] = $this->race(
            ['own-agency', (string) $this->user, '--hold-at=users', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['accept', (string) $this->user, (string) $invite, '--start={barrier}.held', '--me={barrier}.b'],
        );

        $this->assertSame('DONE', $create, 'the agency was written');
        $this->assertStringStartsWith('EXC Exception ' . __('agencyapp::api.user_already_in_agency'), $accept);
        $this->assertGreaterThan(0, $this->owned());
        $this->assertSame($this->owned(), $this->agencyIdOfTheUser(), 'a host in his own agency, not in the inviting one');
        $this->assertSame(0, (int) DB::table('agency_host_invites')->where('id', $invite)->value('status'));
    }

    public function test_the_acceptance_first_then_his_own_agency_is_refused(): void
    {
        $invite = $this->invitation($this->elsewhere);

        [$accept, $create] = $this->race(
            ['accept', (string) $this->user, (string) $invite, '--hold-at=users', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['own-agency', (string) $this->user, '--start={barrier}.held', '--me={barrier}.b'],
        );

        $this->assertSame('DONE', $accept, 'he joined');
        $this->assertStringStartsWith('EXC Modules\AgencyApp\Support\Roles\AgencyMembershipRefused ' . __('agencyapp::api.host_in_another_agency_cannot_own'), $create);
        $this->assertSame(0, $this->owned(), 'no agency for a host of another agency');
        $this->assertSame($this->elsewhere, $this->agencyIdOfTheUser());
    }
}
