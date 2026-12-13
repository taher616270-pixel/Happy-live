<?php

namespace Modules\AgencyApp\Tests\Feature;

use App\Models\User;
use Modules\AgencyApp\Traits\AuthorizesAgencyAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * THE PLATFORM-ADMIN CHECK COMPARED TWO DIFFERENT ID SPACES.
 *
 * Code under test: Modules/AgencyApp/Traits/AuthorizesAgencyAccess.php::isAppAdmin()
 *
 *     $admin = Admin::find($user->id);        // admin_users.id
 *
 * $user is an App\Models\User, so $user->id is a users.id. Admin::find() looks
 * that number up as admin_users.id. The two tables have independent
 * auto-increments and both start at 1, so the numbers overlap for their whole
 * length: every app user whose id happens to equal the id of an admin_users row
 * carrying the admin role was answered "yes, platform admin".
 *
 * The real bridge between the two tables is admin_users.app_id - a UNIQUE,
 * nullable column that holds a users.id. Admin::user() is
 * belongsTo(User::class, 'app_id'), AdminUsersController validates it as
 * unique:admin_users,app_id|exists:users,id, and every grid filters app_id != 0.
 * admin_users.id is a panel-row number and is bound to nobody.
 *
 * isAppAdmin() short-circuits managesAgency(), which is the write/money gate for
 * the whole agency surface, so this was a straight privilege escalation.
 *
 * Locked here:
 *   1. the collision is refused: users.id N never authenticates as admin_users.id N;
 *   2. the genuine platform admin - matched on app_id - still passes;
 *   3. the collision does not hand a stranger management of a foreign agency;
 *   4. an admin row without the admin role is still not an admin;
 *   5. an admin row with no app_id at all binds to no user (fail closed).
 */
class AgencyAdminIdentitySpoofTest extends TestCase
{
    use ProvisionsAdminRbac;

    use DatabaseTransactions;
    use AuthorizesAgencyAccess;

    /** An id that is free in BOTH tables, so it can be forced into both. */
    private int $collidingId;

    private int $adminRoleId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->collidingId = 1000 + max(
            (int) DB::table('users')->max('id'),
            (int) DB::table('admin_users')->max('id')
        );

        $this->adminRoleId = $this->adminRoleId('admin', ['name' => 'Admin']);
    }

    private function makeUser(string $label, ?int $forceId = null): int
    {
        $row = [
            'name'       => $label,
            'uid'       => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10),
            'status'     => 1,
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

    /**
     * A panel account. $appId is the users.id it is genuinely bound to; null is
     * the common case of a staff login with no app-side user at all.
     */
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

    private function makeAgency(string $name): int
    {
        return DB::table('agencies')->insertGetId([
            'type'       => 1,
            'owner_id'   => 0,
            'name'       => $name,
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * THE VULNERABILITY.
     *
     * A plain app user - no agency, no panel account, no roles - whose users.id
     * merely equals the id of some admin_users row.
     */
    public function test_a_plain_user_cannot_borrow_an_admin_row_that_shares_its_number(): void
    {
        // The panel account is bound to a DIFFERENT person entirely.
        $someoneElse = $this->makeUser('QA Spoof Genuine Admin Holder');
        $this->makeAdminRow($this->collidingId, $someoneElse);

        $this->makeUser('QA Spoof Impostor', $this->collidingId);
        $impostor = User::find($this->collidingId);

        $this->assertSame(
            $this->collidingId,
            (int) $impostor->id,
            'test setup failed to force the id collision'
        );

        $this->assertFalse(
            $this->isAppAdmin($impostor),
            'a plain app user was accepted as a platform admin because users.id '
            . $this->collidingId . ' collides with admin_users.id ' . $this->collidingId
        );
    }

    /**
     * THE OTHER HALF: the real admin must not be locked out.
     *
     * Bound through app_id, and deliberately given an admin_users.id that does
     * NOT equal their users.id - so passing can only be the app_id lookup.
     */
    public function test_the_genuine_platform_admin_still_passes(): void
    {
        // Both ids are forced, because the two auto-increments sit in the same
        // numeric range and will otherwise hand out the SAME number to both
        // tables - which would let a still-broken guard pass by accident.
        $adminUserId = $this->makeUser('QA Spoof Real Admin', $this->collidingId);
        $adminRowId  = $this->makeAdminRow($this->collidingId + 7, $adminUserId);

        $this->assertNotSame(
            $adminRowId,
            $adminUserId,
            'the fixture must not let admin_users.id equal users.id, or it proves nothing'
        );

        $this->assertTrue(
            $this->isAppAdmin(User::find($adminUserId)),
            'the real platform admin lost their access'
        );
    }

    /**
     * The escalation the collision actually bought: isAppAdmin() short-circuits
     * managesAgency(), the gate in front of every agency write and money screen.
     */
    public function test_the_collision_does_not_hand_over_a_foreign_agency(): void
    {
        $foreign = $this->makeAgency('QA Spoof Foreign Agency');
        DB::table('agencies')->where('id', $foreign)
            ->update(['app_owner_id' => $this->makeUser('QA Spoof Foreign Owner')]);

        $this->makeAdminRow($this->collidingId, null);
        $this->makeUser('QA Spoof Impostor', $this->collidingId);

        $this->assertFalse(
            $this->managesAgency(User::find($this->collidingId), $foreign),
            'an id collision granted management of an agency the user has nothing to do with'
        );
    }

    /** A panel account bound to this user, but without the role, is not an admin. */
    public function test_a_bound_panel_account_without_the_admin_role_is_not_an_admin(): void
    {
        $userId = $this->makeUser('QA Spoof Roleless Staff');
        $this->makeAdminRow(null, $userId, false);

        $this->assertFalse(
            $this->isAppAdmin(User::find($userId)),
            'a panel account with no admin role was treated as a platform admin'
        );
    }

    /**
     * Fail closed on an unbound row: app_id NULL / 0 / empty belongs to nobody,
     * and must never be matched by a user id - least of all by a falsy or a
     * loose numeric comparison.
     */
    public function test_an_unbound_admin_row_binds_to_no_user(): void
    {
        foreach ([null, '0', ''] as $unbound) {
            $this->makeAdminRow(null, $unbound);

            $userId = $this->makeUser('QA Unbound Probe');

            $this->assertFalse(
                $this->isAppAdmin(User::find($userId)),
                'a user matched an admin row whose app_id is ' . var_export($unbound, true)
            );
        }
    }

    public function test_a_null_user_is_never_an_admin(): void
    {
        $this->assertFalse($this->isAppAdmin(null));
    }

    /**
     * The admin's actual power, not just the boolean: a platform admin manages
     * an agency they neither own nor belong to. If the fix had narrowed
     * isAppAdmin() to "nobody", every test above would still be green and the
     * panel would be locked out of every agency, so this asserts the positive.
     */
    public function test_the_genuine_platform_admin_still_manages_a_foreign_agency(): void
    {
        $foreign = $this->makeAgency('QA Spoof Foreign Agency');
        DB::table('agencies')->where('id', $foreign)
            ->update(['app_owner_id' => $this->makeUser('QA Spoof Foreign Owner')]);

        $adminUserId = $this->makeUser('QA Spoof Real Admin', $this->collidingId);
        $this->makeAdminRow($this->collidingId + 7, $adminUserId);

        $this->assertTrue(
            $this->managesAgency(User::find($adminUserId), $foreign),
            'the platform admin lost management of an agency they do not own'
        );
    }
}
