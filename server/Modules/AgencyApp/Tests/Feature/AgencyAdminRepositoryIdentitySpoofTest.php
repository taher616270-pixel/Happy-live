<?php

namespace Modules\AgencyApp\Tests\Feature;

use Modules\AgencyApp\Services\Domain\AgencyHostInviteService;
use Modules\AgencyApp\Services\Domain\AgencyService;
use App\Models\User;
use Exception;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * THE SAME TWO-ID-SPACES BUG, STILL LIVE IN AdminRepository::findById().
 *
 * AuthorizesAgencyAccess::isAppAdmin() was fixed today to bridge the app account
 * and the panel account through admin_users.app_id. The identical comparison was
 * left standing in a second place:
 *
 *     the former app/Domain/Repositories/AdminRepository.php:19 (deleted)
 *         public function findById($userId) { return $this->model->find($userId); }
 *
 * Every caller hands it a users.id, and the model is App\Models\Admin
 * (table admin_users), so the number is looked up as admin_users.id. The two
 * auto-increments run over the same range, so the lookup answers with a panel
 * account belonging to a stranger - or with nothing at all for the real admin,
 * whose admin_users.id almost never equals their users.id.
 *
 * Four call sites, all of them the admin gate of an agency endpoint:
 *   AgencyService.php:523   actionRequestAgency() - approve/refuse an application
 *   AgencyService.php:1215  hostReport()          - read any host's monthly report
 *   AgencyService.php:1314  get_user()            - act as ANY user_id
 *   AgencyHostInviteService.php:88  get_user()    - same, for the invite surface
 *
 * Locked here, for every call site and in BOTH directions:
 *   1. a colliding users.id does not buy the admin branch;
 *   2. the genuine app_id-bound platform admin keeps it.
 */
class AgencyAdminRepositoryIdentitySpoofTest extends TestCase
{
    use ProvisionsAdminRbac;

    use DatabaseTransactions;

    private int $adminRoleId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRoleId = $this->adminRoleId('admin', ['name' => 'Admin']);
    }

    // ------------------------------------------------------------- fixtures

    private function makeUser(string $label, ?int $forceId = null): int
    {
        $row = [
            'name'       => $label,
            'uid'       => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10),
            'status'     => 1,
            'agency_id'  => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($forceId !== null) {
            $row['id'] = $forceId;
            DB::table('users')->insert($row);

            return $forceId;
        }

        return DB::table('users')->insertGetId($row);
    }

    /** A panel account. $appId is the users.id it is genuinely bound to. */
    private function makeAdminRow(?int $forceId, $appId, bool $withAdminRole = true): int
    {
        $row = [
            'email'         => 'qaadm' . substr(bin2hex(random_bytes(6)), 0, 10),
            'password'         => bcrypt('secret'),
            'name'             => 'QA Panel Account',
            'app_id'           => $appId === null ? null : (string) $appId,
            'Agency_manger'    => 0,
            'default'          => 0,
            'is_frozen_wallet' => 0,
            'created_at'       => now(),
            'updated_at'       => now(),
        ];

        if ($forceId !== null) {
            $row['id'] = $forceId;
            DB::table('admin_users')->insert($row);
            $adminId = $forceId;
        } else {
            $adminId = DB::table('admin_users')->insertGetId($row);
        }

        if ($withAdminRole) {
            DB::table('admin_role_users')->insert([
                'user_id'    => $adminId,
                'role_id'    => $this->adminRoleId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $adminId;
    }

    private function makeAgency(string $name, ?int $ownerId = null): int
    {
        return DB::table('agencies')->insertGetId([
            'type'         => 1,
            'owner_id'     => 0,
            'app_owner_id' => $ownerId,
            'name'         => $name,
            'status'       => 1,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
    }

    /**
     * The impostor: a plain app user whose users.id merely equals the id of an
     * admin_users row that carries the admin role and is bound to SOMEBODY ELSE.
     *
     * voice-room/meow-live-backend#156: this used to compute the colliding id
     * as `1000 + MAX(id)` and force BOTH tables onto it. MAX(id) only sees
     * COMMITTED rows, but InnoDB's auto-increment counter is never rolled back
     * with a transaction - so any earlier agency test in the same process that
     * inserted (and then rolled back via DatabaseTransactions) could leave the
     * counter sitting past `MAX(id) + 1000`, and the very next unforced insert
     * (the "someone else" row, two lines below) would land ON the id this
     * fixture was about to force, producing 1062 Duplicate entry for PRIMARY.
     * Letting admin_users hand out the colliding id ITSELF (insertGetId, no
     * forcing) and then forcing only the OTHER table onto that real, just-
     * allocated number removes the guess entirely: MySQL is the one deciding
     * the number is free, not an arithmetic estimate taken before other
     * inserts had a chance to move the counter.
     */
    private function impostor(): User
    {
        $someoneElse = $this->makeUser('QA Repo Spoof Genuine Holder');
        $collidingId = $this->makeAdminRow(null, $someoneElse);
        $this->makeUser('QA Repo Spoof Impostor', $collidingId);

        return User::find($collidingId);
    }

    /**
     * The real thing: bound through app_id, with an admin_users.id deliberately
     * different from the users.id, so passing can only be the app_id lookup.
     *
     * Both ids come from their own table's auto-increment now (see impostor()
     * above for why forcing them off a precomputed MAX(id) was unsafe); two
     * independent counters landing on the same next value is exactly what
     * assertNotSame below exists to catch, not something worth forcing apart.
     */
    private function genuineAdmin(): User
    {
        $userId = $this->makeUser('QA Repo Spoof Real Admin');
        $rowId  = $this->makeAdminRow(null, $userId);

        $this->assertNotSame($rowId, $userId, 'fixture must not let admin_users.id equal users.id');

        return User::find($userId);
    }

    /**
     * Bind a request into the container: hostReport() and the two get_user()
     * variants read the caller off the global request(), not off an argument.
     */
    private function requestAs(User $actor, array $input = []): Request
    {
        $request = Request::create('/api/qa-probe', 'POST', $input);
        // Order matters: AuthServiceProvider registers a rebinding handler on
        // 'request' that REPLACES the user resolver with the auth guard's, so a
        // resolver set before the instance() call is silently thrown away and
        // $request->user() comes back null.
        $this->app->instance('request', $request);
        $request->setUserResolver(fn () => $actor);

        return $request;
    }

    private function agencyService(): AgencyService
    {
        return $this->app->make(AgencyService::class);
    }

    // ------------------------------------------- 1. AgencyService::get_user()

    /**
     * THE VULNERABILITY - AgencyService.php:1314.
     *
     * get_user() is the entry gate of agency-data, host-daily-report and
     * host-agency-edit. Passing user_id switches it into "admin acting as that
     * user" mode; the impostor gets that mode for free and every one of those
     * endpoints then runs against the victim's agency - including the WRITE in
     * editAgency(), which renames the victim's agency.
     */
    public function test_agency_service_get_user_refuses_a_colliding_id(): void
    {
        $victim  = $this->makeUser('QA Repo Spoof Victim');
        $request = $this->requestAs($this->impostor(), ['user_id' => $victim]);

        $this->assertNull(
            $this->agencyService()->get_user($request),
            'AgencyService::get_user() handed a stranger the account of users.id ' . $victim
            . ' because their users.id collides with an admin_users.id'
        );
    }

    public function test_agency_service_get_user_still_serves_the_genuine_admin(): void
    {
        $victim  = $this->makeUser('QA Repo Spoof Target');
        $request = $this->requestAs($this->genuineAdmin(), ['user_id' => $victim]);

        $resolved = $this->agencyService()->get_user($request);

        $this->assertNotNull($resolved, 'the real platform admin lost the act-as-user branch');
        $this->assertSame($victim, (int) $resolved->id);
    }

    /** A plain user with no admin row at all must keep getting nothing. */
    public function test_agency_service_get_user_refuses_a_plain_user(): void
    {
        $victim  = $this->makeUser('QA Repo Spoof Victim');
        $nobody  = User::find($this->makeUser('QA Repo Spoof Nobody'));
        $request = $this->requestAs($nobody, ['user_id' => $victim]);

        $this->assertNull($this->agencyService()->get_user($request));
    }

    /** Without user_id the caller still resolves to themselves. */
    public function test_agency_service_get_user_returns_self_without_user_id(): void
    {
        $selfId  = $this->makeUser('QA Repo Spoof Self');
        $request = $this->requestAs(User::find($selfId));

        $this->assertSame($selfId, (int) $this->agencyService()->get_user($request)->id);
    }

    // ------------------------------------ 2. AgencyHostInviteService::get_user()

    /**
     * THE VULNERABILITY - AgencyHostInviteService.php:88.
     *
     * Byte-for-byte the same gate, in front of writes: inviteAgency() creates an
     * invitation in the victim's agency, and inviteAction() accepts or refuses
     * invitations in the victim's name.
     */
    public function test_invite_service_get_user_refuses_a_colliding_id(): void
    {
        $victim  = $this->makeUser('QA Invite Spoof Victim');
        $request = $this->requestAs($this->impostor(), ['user_id' => $victim]);

        $this->assertNull(
            $this->app->make(AgencyHostInviteService::class)->get_user($request),
            'AgencyHostInviteService::get_user() let a stranger act as users.id ' . $victim
        );
    }

    public function test_invite_service_get_user_still_serves_the_genuine_admin(): void
    {
        $victim  = $this->makeUser('QA Invite Spoof Target');
        $request = $this->requestAs($this->genuineAdmin(), ['user_id' => $victim]);

        $resolved = $this->app->make(AgencyHostInviteService::class)->get_user($request);

        $this->assertNotNull($resolved, 'the real platform admin lost the act-as-user branch');
        $this->assertSame($victim, (int) $resolved->id);
    }

    // ----------------------------------------- 3. AgencyService::hostReport()

    /**
     * THE VULNERABILITY - AgencyService.php:1215.
     *
     * hostReport() lets the caller through on four alternatives; the first is
     * "is the caller a platform admin". The impostor takes it and reads a host
     * they have nothing to do with: monthly diamonds, last month's diamonds,
     * join date, last-active timestamp, per-day hours and per-day diamonds for
     * the whole month, plus the host's name, uid and avatar.
     */
    public function test_host_report_refuses_a_colliding_id(): void
    {
        $foreignAgency = $this->makeAgency('QA Repo Spoof Foreign Agency', $this->makeUser('QA Foreign Owner'));
        $host = User::factory()->create();
        DB::table('users')->where('id', $host->id)->update(['agency_id' => $foreignAgency]);

        $this->requestAs($this->impostor());

        try {
            $report = $this->agencyService()->hostReport($host->id);
        } catch (Exception $e) {
            $this->assertSame(
                __('agencyapp::api.user_not_in_your_agency'),
                $e->getMessage(),
                'hostReport() failed for a reason other than the authorization gate'
            );

            return;
        }

        $this->fail(
            'a stranger read the full monthly report of host ' . $host->id
            . ' (monthly_diamond: ' . var_export($report['monthly_diamond'] ?? null, true)
            . ', name: ' . var_export($report['host']['name'] ?? null, true) . ')'
        );
    }

    public function test_host_report_still_serves_the_genuine_admin(): void
    {
        $foreignAgency = $this->makeAgency('QA Repo Spoof Foreign Agency', $this->makeUser('QA Foreign Owner'));
        $host = User::factory()->create();
        DB::table('users')->where('id', $host->id)->update(['agency_id' => $foreignAgency]);

        $this->requestAs($this->genuineAdmin());

        $report = $this->agencyService()->hostReport($host->id);

        $this->assertSame((int) $host->id, (int) $report['host']['id'], 'the platform admin lost host-report');
    }

    /** The host reading their own report is not an admin question. */
    public function test_host_report_still_serves_the_host_themselves(): void
    {
        $host = User::factory()->create();
        $this->requestAs($host);

        $report = $this->agencyService()->hostReport($host->id);

        $this->assertSame((int) $host->id, (int) $report['host']['id']);
    }

    // --------------------------------- 4. AgencyService::actionRequestAgency()

    /**
     * THE VULNERABILITY - AgencyService.php:523.
     *
     * The heaviest of the four: this endpoint approves an agency application or,
     * on any status other than 1, SOFT-DELETES the agency and cascades through
     * AgencyObserver::deleted() - dropping its join requests, detaching the owner
     * and kicking every member.
     *
     * The probe uses an agency id that does not exist, so the assertion is about
     * the gate alone and nothing is destroyed: the vulnerable code walks past
     * "notAdmin" and dies later on "agency not found", which is proof it accepted
     * the impostor as the deciding admin.
     */
    public function test_action_request_agency_refuses_a_colliding_id(): void
    {
        $request = $this->requestAs($this->impostor(), ['agency_id' => 999999999, 'status' => 0]);

        try {
            $this->agencyService()->actionRequestAgency($request);
        } catch (Exception $e) {
            $this->assertSame(
                __('agencyapp::api_responses.notAdmin'),
                $e->getMessage(),
                'actionRequestAgency() accepted a stranger as the deciding platform admin: it walked '
                . 'past the admin gate and only stopped at "' . $e->getMessage() . '"'
            );

            return;
        }

        $this->fail('actionRequestAgency() did not refuse the impostor at all');
    }

    public function test_action_request_agency_still_serves_the_genuine_admin(): void
    {
        $request = $this->requestAs($this->genuineAdmin(), ['agency_id' => 999999999, 'status' => 0]);

        try {
            $this->agencyService()->actionRequestAgency($request);
            $this->fail('the probe agency id should not resolve');
        } catch (Exception $e) {
            $this->assertSame(
                'agency not found',
                $e->getMessage(),
                'the real platform admin was refused the agency decision endpoint'
            );
        }
    }

    // ------------------------------------------------------ fail-closed edges

    /**
     * Fail closed on an unbound panel row: app_id NULL/0/empty belongs to nobody
     * and must never be matched by a user id.
     */
    public function test_an_unbound_admin_row_never_unlocks_the_admin_branch(): void
    {
        foreach ([null, '0', ''] as $unbound) {
            $adminRowId = $this->makeAdminRow(null, $unbound);
            $probeId    = $this->makeUser('QA Unbound Probe', $adminRowId + 1);
            $victim     = $this->makeUser('QA Unbound Victim');

            $request = $this->requestAs(User::find($probeId), ['user_id' => $victim]);

            $this->assertNull(
                $this->agencyService()->get_user($request),
                'a user matched an admin row whose app_id is ' . var_export($unbound, true)
            );
        }
    }

    /**
     * app_id is a varchar. Compared against a number, MySQL coerces " 12" to 12
     * and matches, so the guard has to compare string to string.
     */
    public function test_a_padded_app_id_does_not_match_a_numeric_user_id(): void
    {
        $victim = $this->makeUser('QA Coercion Victim');
        $probe  = $this->makeUser('QA Coercion Probe');

        $adminRowId = $this->makeAdminRow(null, null);
        DB::table('admin_users')->where('id', $adminRowId)->update(['app_id' => ' ' . $probe]);
        DB::table('admin_role_users')->insert([
            'user_id'    => $adminRowId,
            'role_id'    => $this->adminRoleId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = $this->requestAs(User::find($probe), ['user_id' => $victim]);

        $this->assertNull(
            $this->agencyService()->get_user($request),
            'a padded app_id was coerced into a numeric match'
        );
    }

    /** A soft-deleted panel account is not an admin - Bd writes the same table. */
    public function test_a_soft_deleted_panel_account_is_not_an_admin(): void
    {
        $victim  = $this->makeUser('QA Deleted Victim');
        $adminId = $this->makeUser('QA Deleted Admin');
        $rowId   = $this->makeAdminRow(null, $adminId);
        DB::table('admin_users')->where('id', $rowId)->update(['deleted_at' => now()]);

        $request = $this->requestAs(User::find($adminId), ['user_id' => $victim]);

        $this->assertNull(
            $this->agencyService()->get_user($request),
            'a soft-deleted panel account still opened the act-as-any-user branch'
        );
    }
}
