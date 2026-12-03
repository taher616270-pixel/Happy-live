<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * (The users-settings screen this guard first covered was removed by the owner's decision; admin/report_user is the screen
 * that still edits a users row and carries the same form, so the guard lives here. The balance-ledger cases are covered by
 * Wallet's ReportUserCoinAdjustmentLogTest and the deduct-balance button.)
 *
 * Three columns on admin/report_user that belong to the runtime, not to an
 * operator: `remember_token`, `now_room_uid` and `family_id`.
 *
 * 8641570 fixed this exact shape on the seventeen balance columns and left
 * these three behind, named in its own closing paragraph. They are the
 * identical defect: the form renders whatever the row held when the page was
 * drawn and laravel-admin writes it back verbatim, so pressing Save restores a
 * snapshot over whatever the runtime has done since. On a balance that mints
 * money. On these three it rewrites session, presence and membership state
 * that no admin ever typed.
 *
 * It matters NOW and did not before: until 8641570 this screen threw on every
 * save for every admin, so none of these writes ever reached a column. The
 * screen started saving today, which is when these three went live.
 *
 * The reverse risk is the point of the last test: a fix that pins a field an
 * operator legitimately needs is an outage wearing a fix's clothes, so an
 * ordinary edit is asserted to still land after everything else here is
 * pinned.
 */
class AdminSaveDoesNotSignTheUserOutTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Family', 'AgencyApp');

        // admin/report_user carries the 'web-agency-feature' middleware, a bare cache read; absent, every request 403s
        \Illuminate\Support\Facades\Cache::put('host_agency', 1);

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin form guards need the MySQL schema.');
        }
    }

    /**
     * The names this form posts at attributes `users` does not have.
     *
     * Stripping them is what lets a save reach a column at all, and it is the
     * reason every assertion below asks a real question: on the pre-8641570
     * controller the save died in a mutator before writing anything, so an
     * untouched repost left every column alone and all of this would have
     * passed green against a screen that was completely broken. That is this
     * repo's documented "green tests that never ran" failure.
     */
    private const CRASHERS = ['monthly_diamond_received', 'lang', 'current_app_version'];

    /**
     * An operator who can reach admin/report_user and edit there.
     *
     * type='employee' is not decoration: AuthenticateWeb logs anything else out
     * of /admin/* and bounces it to the login page, so an actor built with
     * type='administrator' never reaches the controller and every assertion
     * below would pass against a 302.
     */
    private function loginAsUserSettingOperator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-signout-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-SignOut',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'uid'         => (string) random_int(10000000, 99999999),
            'type_user'    => 0,
            'agency_id'    => 0,
            'now_room_uid' => 0,
            'family_id'    => 0,
        ]);
    }

    /**
     * The payload the admin's browser would actually send: every input the edit
     * page rendered, at the values it rendered them. Scraped rather than
     * hand-built, because reasoning about this form from the controller source
     * has got the submitted set wrong every previous time.
     */
    private function renderedEditPayload(int $userId): array
    {
        $response = $this->get('/admin/report_user/' . $userId . '/edit');
        $response->assertOk();

        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);

        $payload = [];

        foreach ($xpath->query('//form//input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type'));

            if ($name === '' || in_array($name, ['_token', '_method'], true)) {
                continue;
            }
            if (in_array($type, ['file', 'submit', 'button'], true)) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio'], true) && ! $input->hasAttribute('checked')) {
                continue;
            }

            $payload[$name] = $input->getAttribute('value');
        }

        foreach ($xpath->query('//form//textarea') as $textarea) {
            if ($textarea->getAttribute('name') !== '') {
                $payload[$textarea->getAttribute('name')] = $textarea->textContent;
            }
        }

        foreach ($xpath->query('//form//select') as $select) {
            if ($select->getAttribute('name') === '') {
                continue;
            }

            $value = '';
            foreach ($xpath->query('.//option', $select) as $option) {
                if ($option->hasAttribute('selected')) {
                    $value = $option->getAttribute('value');
                    break;
                }
            }

            $payload[$select->getAttribute('name')] = $value;
        }

        return $payload;
    }

    private function openEditPage(int $userId): array
    {
        return array_diff_key($this->renderedEditPayload($userId), array_flip(self::CRASHERS));
    }

    private function save(int $userId, array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->put('/admin/report_user/' . $userId, $payload + [
            '_token'  => csrf_token(),
            '_method' => 'PUT',
        ]);
    }

    private function column(int $userId, string $column)
    {
        return DB::table('users')->where('id', $userId)->value($column);
    }

    /**
     * A remember token is rotated by the runtime, never by an operator.
     *
     * The measured sequence: the page renders the token the row holds, the user
     * signs in again and the runtime issues a new one, the admin presses Save
     * without touching anything - and the row goes back to the token from the
     * render. 2907fe7 established what this column is in this codebase: a live
     * authentication channel whose stale value is exactly the artefact of a
     * theft, which is why three staff portals clear it on a password change.
     */
    public function test_a_routine_save_does_not_rewrite_the_remember_token(): void
    {
        $this->loginAsUserSettingOperator();

        $user = $this->makeUser(['remember_token' => 'token-at-render']);

        $payload = $this->openEditPage($user->id);

        // While the page sits open the user signs in again.
        DB::table('users')->where('id', $user->id)->update(['remember_token' => 'token-after-relogin']);

        $this->save($user->id, $payload);

        $this->assertSame('token-after-relogin', $this->column($user->id, 'remember_token'),
            'the save reinstated the authentication token the page had rendered');
    }

    /**
     * And it may not be written by hand either.
     *
     * The lesson 8641570 learned on display(): dropping the input is not the
     * guard, because Form::prepareUpdate() writes any DECLARED field whose name
     * turns up in the request. An operator who can post an arbitrary
     * remember_token can plant one - session fixation by form field.
     */
    public function test_a_remember_token_posted_by_hand_is_discarded(): void
    {
        $this->loginAsUserSettingOperator();

        $user = $this->makeUser(['remember_token' => 'genuine-token']);

        $payload = $this->openEditPage($user->id);
        $payload['remember_token'] = 'planted-by-the-operator';

        $this->save($user->id, $payload);

        $this->assertSame('genuine-token', $this->column($user->id, 'remember_token'));
    }

    /**
     * The token is a credential, and this screen printed it.
     *
     * User::$hidden lists remember_token precisely so it never leaves the
     * application - and that hiding is also the mechanism of the wipe above:
     * laravel-admin builds the field's value from the model's array form, does
     * not find a hidden attribute there, and renders an EMPTY input. So the
     * page never showed the token, and every save posted '' over it. Not a
     * race with a rotation: an unconditional NULL on every save by every
     * admin, which is why this one is not merely a snapshot problem.
     *
     * Both halves are asserted. detail() had no such excuse: Show reads the
     * attribute directly and printed the credential to any operator.
     */
    public function test_the_screen_neither_offers_nor_prints_the_remember_token(): void
    {
        $this->loginAsUserSettingOperator();

        $user = $this->makeUser(['remember_token' => 'SECRETREMEMBERVALUE']);

        $this->assertArrayNotHasKey('remember_token', $this->renderedEditPayload($user->id),
            'the edit form still posts back a field for an authentication credential');

        $this->assertStringNotContainsString(
            'SECRETREMEMBERVALUE',
            $this->get('/admin/report_user/' . $user->id)->getContent(),
            'the detail page prints the user authentication credential'
        );
    }

    /**
     * now_room_uid is the live presence marker: it is written on room enter
     * (EnteranceRoomServices:139) and cleared on every exit path, and it is the
     * sole gate on the "in a room" state the app shows (UserResource:191,
     * UserDataHelper::formatNowRoom, NowRoomResource, RoomRepository:486).
     *
     * The admin opens the page while the user is nowhere, the user joins a
     * room, the admin saves - and the user is marked as being nowhere while
     * sitting in the room. Nothing asks again: the marker is only rewritten by
     * the next enter or exit.
     */
    public function test_a_routine_save_does_not_clear_the_room_the_user_is_in(): void
    {
        $this->loginAsUserSettingOperator();

        $owner = $this->makeUser();
        $user  = $this->makeUser();

        Room::query()->create([
            'numid'     => (string) random_int(100000, 999999),
            'uid'       => $owner->id,
            'room_name' => 'QA room',
        ]);

        $payload = $this->openEditPage($user->id);

        // While the page sits open the user enters the room.
        DB::table('users')->where('id', $user->id)->update(['now_room_uid' => $owner->id]);

        $this->save($user->id, $payload);

        $this->assertSame((int) $owner->id, (int) $this->column($user->id, 'now_room_uid'),
            'the save marked a user who is sitting in a room as being nowhere');

        $this->assertNotEmpty(
            (array) \App\Support\UserPayload::value($nowUser = User::find($user->id), 'now_room', $nowUser, []),
            'and the profile stopped reporting the room the user is actually in'
        );
    }

    /**
     * The other direction, which is the worse one: the save must not put the
     * user back into a room they have left.
     *
     * A resurrected marker is not a stale display. Room::where('uid', ...) on
     * this column is how BanUser:58 and BanUserId:35 pick the room to act on,
     * and the profile badge invites other users to follow the person into a
     * room they are not in.
     */
    public function test_a_routine_save_does_not_put_the_user_back_in_a_room_they_left(): void
    {
        $this->loginAsUserSettingOperator();

        $owner = $this->makeUser();
        $user  = $this->makeUser();

        DB::table('users')->where('id', $user->id)->update(['now_room_uid' => $owner->id]);

        $payload = $this->openEditPage($user->id);

        // While the page sits open the user quits the room.
        DB::table('users')->where('id', $user->id)->update(['now_room_uid' => 0]);

        $this->save($user->id, $payload);

        $this->assertSame(0, (int) $this->column($user->id, 'now_room_uid'),
            'the save put the user back into a room they had already left');
    }

    /**
     * users.family_id is a MIRROR of the family_users pivot, not the record.
     *
     * Every legitimate membership change writes both, in one place:
     * FamilyController:337-357 inserts or moves the family_users row and
     * updates the mirror, FamilyController:273 and KickOfFamilyAction clear
     * both on removal. A bare number field on this screen moves only the
     * mirror, so a value typed here produces a user who displays a family they
     * are not a member of - and a value REPOSTED here silently undoes a join or
     * a kick that happened while the page was open. That is why this field is
     * pinned rather than repaired: the working editor already exists elsewhere.
     */
    public function test_a_routine_save_does_not_change_family_membership(): void
    {
        $this->loginAsUserSettingOperator();

        $user = $this->makeUser();

        $payload = $this->openEditPage($user->id);

        // While the page sits open the user joins family 77.
        DB::table('users')->where('id', $user->id)->update(['family_id' => 77]);

        $this->save($user->id, $payload);

        $this->assertSame(77, (int) $this->column($user->id, 'family_id'),
            'the save reverted a family membership the family panel had granted');
    }

    /**
     * getFamilyIdAttribute() returns null for 0, so the field renders empty and
     * an untouched save writes that emptiness back over the stored 0 - a column
     * flipped from one "no family" spelling to the other by a save that changed
     * nothing. Two spellings are what forces every reader to carry
     * whereNull(...)->orWhere(..., 0) (FreeUserController:153).
     */
    public function test_a_routine_save_does_not_flip_a_zero_family_id_to_null(): void
    {
        $this->loginAsUserSettingOperator();

        $user = $this->makeUser();

        $this->save($user->id, $this->openEditPage($user->id));

        $this->assertNotNull($this->column($user->id, 'family_id'),
            'the stored 0 was rewritten as NULL by a save that changed nothing');
        $this->assertSame(0, (int) $this->column($user->id, 'family_id'));
    }

    /**
     * The presence marker is declared as a display field: it draws no input, so a routine save never posts it and the tests above
     * pass without the ignore list. What the ignore list guards is a value posted by hand: Form::prepareUpdate() writes any declared
     * field whose name turns up in the request, so an operator could move a user into (or out of) a room by form field.
     */
    public function test_a_room_marker_posted_by_hand_is_discarded(): void
    {
        $this->loginAsUserSettingOperator();

        $owner = $this->makeUser();
        $user  = $this->makeUser();

        $payload = $this->openEditPage($user->id);
        $payload['now_room_uid'] = (string) $owner->id;

        $this->save($user->id, $payload);

        $this->assertSame(0, (int) $this->column($user->id, 'now_room_uid'),
            'a presence marker typed into the request was written to the row');
    }

    /**
     * The claim in the title, driven end to end.
     *
     * The app authenticates with a Sanctum device-session token, so "still
     * signed in" is asserted the only way that means anything here: the same
     * bearer still passes auth:sanctum AND CheckLatestToken after the admin
     * saves.
     */
    public function test_the_users_session_survives_an_admin_save(): void
    {
        $this->loginAsUserSettingOperator();

        $user   = $this->makeUser();
        $bearer = $user->createToken('app')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $bearer)
            ->getJson('/api/profile/visitors')
            ->assertOk();

        $this->save($user->id, $this->openEditPage($user->id));

        $this->withHeader('Authorization', 'Bearer ' . $bearer)
            ->getJson('/api/profile/visitors')
            ->assertOk();
    }

    /**
     * The reverse risk, and the test that decides whether the change may ship.
     *
     * This screen came back from the dead today. Pinning one field too many
     * turns a just-repaired editor into a read-only page, so the ordinary edits
     * it exists for are asserted to still land - including a field of each
     * shape that sits next to a pinned one, so a too-wide ignore() cannot hide
     * here.
     */
    public function test_an_ordinary_edit_still_saves(): void
    {
        $this->loginAsUserSettingOperator();

        $user = $this->makeUser(['name' => 'before', 'bio' => 'old bio']);

        $payload = $this->openEditPage($user->id);
        $payload['name']      = 'after';
        $payload['bio']       = 'new bio';
        $payload['agency_id'] = '12';
        $payload['vip']       = '3';

        $this->save($user->id, $payload)->assertRedirect();

        $this->assertSame('after', $this->column($user->id, 'name'));
        $this->assertSame('new bio', $this->column($user->id, 'bio'));
        $this->assertSame(0, (int) $this->column($user->id, 'agency_id'), 'the base user form no longer writes agency_id (the agencies feature owns it)');
        $this->assertSame(3, (int) $this->column($user->id, 'vip'));
    }
}
