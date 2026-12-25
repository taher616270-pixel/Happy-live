<?php

namespace Modules\VoiceRooms\Tests\Feature\Privileges;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Modules\VoiceRooms\Domain\Repositories\RoomUsersRepository;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider;
use Modules\VoiceRooms\Support\VipRoomPrivileges;
use Tests\Feature\Regression\RegressionTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * VIP privileges 16 (hidden room) and 17 (anonymous entry) work inside the rooms again, each registered by the rooms
 * and asked with `vip.privilege_has`. The holder through his level is hidden, the one without is not, and with the kind unregistered
 * (the rooms feature closed) the level row changes nothing.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Vip')]
class HiddenRoomAndAnonymousEntryPrivilegeTest extends RegressionTestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use \Tests\Concerns\ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Vip');
        Cache::forget('rooms:blocked_user_ids');
    }

    private function privilegeId(int $type): int
    {
        $existing = DB::table('vip_privileges')->where('type', $type)->value('id');

        return (int) ($existing ?: DB::table('vip_privileges')->insertGetId([
            'name' => 'P' . $type, 'title' => 't', 'img1' => 'a.png', 'img2' => 'b.png',
            'type' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    /** one level that carries the kind, as [its id, its level number] */
    private function level(int $type): array
    {
        // a level no row holds yet: o_vips.level is unique, and a random pick could meet one already there
        $level = max(100, (int) DB::table('o_vips')->max('level') + 1);
        $vipId = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'L' . $level, 'img' => 'q.png', 'price' => 1, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $this->privilegeId($type)]);

        return [$vipId, $level];
    }

    /** a user who holds the level */
    private function holderOf(array $level): User
    {
        [$vipId, $number] = $level;
        $holder = $this->makeUser();
        DB::table('users_vips')->insert([
            'user_id' => $holder->id, 'vip_id' => $vipId, 'level' => $number, 'is_used' => 1, 'expire' => time() + 86400 * 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $holder->fresh();
    }

    private function vipUser(int $type): User
    {
        return $this->holderOf($this->level($type));
    }

    private function room(User $owner): Room
    {
        return Room::create([
            'uid' => $owner->id, 'numid' => \Modules\VoiceRooms\Helpers\RoomHelper::generateUniqueNumid(), 'room_name' => 'HR-' . uniqid(),
            'room_status' => 1, 'type' => 'audio', 'room_type' => '', 'pin' => 1,
        ]);
    }

    public function test_the_owner_who_holds_hidden_room_is_a_hidden_owner_and_the_plain_owner_is_not(): void
    {
        $hidden = $this->vipUser(16);
        $plain = $this->makeUser();
        $this->room($hidden);
        $this->room($plain);

        $ids = VipRoomPrivileges::hiddenRoomOwnerIds();

        $this->assertContains($hidden->id, $ids);
        $this->assertNotContains($plain->id, $ids);
    }

    public function test_a_user_card_hides_the_room_of_a_hidden_owner_only(): void
    {
        $hidden = $this->vipUser(16);
        $this->room($hidden);

        $this->assertTrue(\App\Support\UserPayload::value(null, 'hide_room', $hidden, false));
        $this->assertFalse(\App\Support\UserPayload::value(null, 'hide_room', $this->makeUser(), false));
    }

    public function test_hidden_room_does_nothing_while_the_kind_is_not_registered(): void
    {
        $hidden = $this->vipUser(16);
        $this->room($hidden);
        PanelSlots::forget(PrivilegeKinds::PLACE, '16');
        try {
            $this->assertNotContains($hidden->id, VipRoomPrivileges::hiddenRoomOwnerIds());
        } finally {
            VoiceRoomsServiceProvider::registerVipPrivileges();
        }
    }

    public function test_the_people_list_leaves_out_who_entered_anonymously(): void
    {
        $anonymous = $this->vipUser(17);
        $plain = $this->makeUser();

        $list = app(RoomUsersRepository::class)->usersRoom([$anonymous->id, $plain->id])->pluck('users.id')->map(fn ($id) => (int) $id)->all();

        $this->assertSame([$plain->id], $list);
    }

    public function test_anonymous_entry_changes_nothing_while_the_kind_is_not_registered(): void
    {
        $anonymous = $this->vipUser(17);
        PanelSlots::forget(PrivilegeKinds::PLACE, '17');
        try {
            $list = app(RoomUsersRepository::class)->usersRoom([$anonymous->id])->pluck('users.id')->map(fn ($id) => (int) $id)->all();
            $this->assertSame([$anonymous->id], $list);
        } finally {
            VoiceRoomsServiceProvider::registerVipPrivileges();
        }
    }

    public function test_the_anonymous_flag_of_the_user_card_follows_the_level(): void
    {
        $resource = fn (User $u) => (new \App\Http\Resources\Api\V1\UserResource($u->load(['packs', 'eligiblePacks'])))->resolve(request());

        $this->assertTrue($resource($this->vipUser(17))['anonymous']);
        $this->assertFalse($resource($this->makeUser())['anonymous']);
    }

    /** the `anonymous` flag of every user in the answer of GET users/details, by the id the card carries */
    private function detailsFlags(User $viewer, array $ids): array
    {
        Sanctum::actingAs($viewer);
        $response = $this->getJson('/api/users/details?users_ids=' . implode(',', $ids));
        $response->assertOk();
        $flags = [];
        foreach ($response->json('data') as $card) {
            $this->assertArrayHasKey('anonymous', $card, 'the card of user ' . ($card['id'] ?? '?') . ' has no anonymous flag');
            $flags[(int) $card['id']] = $card['anonymous'];
        }

        return $flags;
    }

    public function test_users_details_carries_the_anonymous_flag_of_other_people(): void
    {
        $viewer = $this->makeUser();
        $anonymous = $this->vipUser(17);
        $plain = $this->makeUser();

        $flags = $this->detailsFlags($viewer, [$anonymous->id, $plain->id]);

        $this->assertTrue($flags[$anonymous->id]);
        $this->assertFalse($flags[$plain->id]);
    }

    public function test_users_details_asks_the_vip_once_for_all_the_ids_whatever_their_number(): void
    {
        $viewer = $this->makeUser();
        $level = $this->level(17);
        $few = [$this->holderOf($level)->id, $this->makeUser()->id];
        $many = [];
        for ($i = 0; $i < 50; $i++) {
            $many[] = $i % 2 === 0 ? $this->holderOf($level)->id : $this->makeUser()->id;
        }

        $seen = [];
        $mark = 'small';
        DB::listen(function ($query) use (&$seen, &$mark) {
            if (preg_match('/\b(users_vips|vip_prev|vip_privileges|user_privilege_switches)\b/', $query->sql)) {
                $seen[$mark][] = substr($query->sql, 0, 200);
            }
        });
        $this->detailsFlags($viewer, $few);
        $mark = 'large';
        $this->detailsFlags($viewer, $many);

        $small = count($seen['small'] ?? []);
        $large = count($seen['large'] ?? []);

        $this->assertGreaterThan(0, $small, 'the flag is read from the VIP tables');
        $this->assertSame($small, $large, '2 people and 50 people cost the same VIP reads');
    }

    public function test_users_details_says_false_when_the_kind_is_not_registered(): void
    {
        $anonymous = $this->vipUser(17);
        PanelSlots::forget(PrivilegeKinds::PLACE, '17');
        try {
            $card = $this->getJsonAs($this->makeUser(), '/api/users/details?users_ids=' . $anonymous->id)['data'][0];
            $this->assertFalse($card['anonymous'] ?? false);
        } finally {
            VoiceRoomsServiceProvider::registerVipPrivileges();
        }
    }

    private function getJsonAs(User $viewer, string $url): array
    {
        Sanctum::actingAs($viewer);

        return $this->getJson($url)->assertOk()->json();
    }

    // ---------------------------------------------------------------- where a hidden room must not show

    /** a room of a holder of 16 and a room of an ordinary owner, both open and with people in */
    private function twoRooms(): array
    {
        $hiddenOwner = $this->vipUser(16);
        $openOwner = $this->makeUser();
        $make = fn (User $owner, string $name) => Room::create([
            'uid' => $owner->id, 'numid' => \Modules\VoiceRooms\Helpers\RoomHelper::generateUniqueNumid(), 'room_name' => $name,
            'room_status' => 1, 'type' => 'audio', 'room_type' => '', 'pin' => 1, 'count_room_socket' => 3,
        ]);
        $make($hiddenOwner, 'HIDDEN-' . uniqid());
        $make($openOwner, 'OPEN-' . uniqid());

        return [$hiddenOwner->fresh(), $openOwner->fresh()];
    }

    public function test_the_rooms_list_leaves_out_a_hidden_room_and_keeps_the_open_one(): void
    {
        [$hiddenOwner, $openOwner] = $this->twoRooms();
        Cache::flush();
        Sanctum::actingAs($this->makeUser());

        $body = $this->getJson('/api/rooms?room_type=audio')->assertOk()->getContent();

        $this->assertStringContainsString('OPEN-', $body, 'the open room is listed');
        $this->assertStringNotContainsString('HIDDEN-', $body, 'the hidden room is not');
    }

    public function test_the_search_by_the_owners_id_finds_no_hidden_room(): void
    {
        [$hiddenOwner, $openOwner] = $this->twoRooms();
        $directory = new \Modules\VoiceRooms\Services\EloquentRoomDirectory();
        $viewer = $this->makeUser();

        $this->assertSame([], $directory->searchRooms($viewer->id, (string) $hiddenOwner->uid));
        $this->assertSame([], $directory->searchRoomsV2($viewer->id, (string) $hiddenOwner->uid, []));
        $this->assertNotSame([], $directory->searchRooms($viewer->id, (string) $openOwner->uid), 'the open owner is found');
        $this->assertNotSame([], $directory->searchRoomsV2($viewer->id, (string) $openOwner->uid, []));
    }

    public function test_another_persons_page_of_a_hidden_owners_rooms_shows_none(): void
    {
        [$hiddenOwner, $openOwner] = $this->twoRooms();
        Sanctum::actingAs($this->makeUser());

        $hidden = $this->getJson('/api/rooms/user/' . $hiddenOwner->id)->assertOk()->json('data');
        $open = $this->getJson('/api/rooms/user/' . $openOwner->id)->assertOk()->json('data');

        $this->assertEmpty($hidden['audio'] ?? [], 'a hidden owner has no room on his page');
        $this->assertNotEmpty($open['audio'] ?? [], 'an open owner has');
    }

    public function test_the_random_pick_never_lands_in_a_hidden_room(): void
    {
        [$hiddenOwner, $openOwner] = $this->twoRooms();
        $repository = app(\Modules\VoiceRooms\Domain\Repositories\RoomRepository::class);

        $picked = [];
        for ($i = 0; $i < 25; $i++) {
            $picked[(int) $repository->randomOwner()] = true;
        }

        $this->assertArrayNotHasKey($hiddenOwner->id, $picked);
        $this->assertArrayHasKey($openOwner->id, $picked);
    }

    public function test_the_panel_tab_of_hidden_rooms_lists_the_hidden_one_only(): void
    {
        [$hiddenOwner, $openOwner] = $this->twoRooms();
        Cache::flush();
        $grid = new \Encore\Admin\Grid(new Room());
        $controller = new \Modules\VoiceRooms\Admin\Controllers\RoomController();
        $method = new \ReflectionMethod($controller, 'applyFilterType');
        $method->setAccessible(true);
        $method->invoke($controller, $grid, 'hide_room', $this->makeUser());

        $owners = collect($grid->model()->buildData(false))->pluck('uid')->map(fn ($u) => (int) $u)->all();

        $this->assertContains($hiddenOwner->id, $owners);
        $this->assertNotContains($openOwner->id, $owners);
    }

    public function test_the_panel_can_kick_a_holder_of_kick_protection_the_app_cannot(): void
    {
        $owner = $this->makeUser();
        $room = Room::create([
            'uid' => $owner->id, 'numid' => \Modules\VoiceRooms\Helpers\RoomHelper::generateUniqueNumid(), 'room_name' => 'K-' . uniqid(),
            'room_status' => 1, 'type' => 'audio', 'room_type' => '', 'pin' => 1,
        ]);
        $shielded = $this->vipUser(9);
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-vr-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VR', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(\App\Models\Admin::find($adminId), 'admin');

        $response = app(\Modules\VoiceRooms\Admin\Controllers\RoomController::class)->kickVisitor(
            \Illuminate\Http\Request::create('/', 'POST', ['user_id' => $shielded->id, 'minutes' => 5]),
            $room->id
        );

        $this->assertTrue($response->getData(true)['success'] ?? false, 'the panel removes him');
    }

    public function test_an_anonymous_user_sends_no_entrance_message_and_an_ordinary_one_does(): void
    {
        $sent = [];
        \App\Support\FeatureCalls::register('rooms.push_stream_data', 'rooms', function ($roomName, $payload) use (&$sent): void {
            $sent[] = (string) $payload;
        });
        try {
            $anonymous = $this->vipUser(17);
            $plain = $this->makeUser();

            (new \Modules\VoiceRooms\Jobs\EnterRoomZigoRequest($anonymous, 1))->handle();
            $afterAnonymous = count($sent);
            (new \Modules\VoiceRooms\Jobs\EnterRoomZigoRequest($plain, 1))->handle();
            $afterPlain = count($sent);
        } finally {
            VoiceRoomsServiceProvider::registerFeatureCalls();
        }

        $this->assertSame(0, $afterAnonymous, 'the anonymous user announces nothing: no name, id or picture, no joined line');
        $this->assertGreaterThan(0, $afterPlain, 'an ordinary user does');
        $this->assertStringContainsString((string) $plain->id, implode('', $sent), 'what an ordinary user sends names him');
    }

    public function test_the_entrance_controllers_kick_refuses_a_holder_of_kick_protection(): void
    {
        $owner = $this->makeUser();
        Room::create([
            'uid' => $owner->id, 'numid' => \Modules\VoiceRooms\Helpers\RoomHelper::generateUniqueNumid(), 'room_name' => 'E-' . uniqid(),
            'room_status' => 1, 'type' => 'audio', 'room_type' => '', 'pin' => 1,
        ]);
        $shielded = $this->vipUser(9);
        $controller = app(\Modules\VoiceRooms\Http\Controllers\Api\V1\Room\EnteranceController::class);

        $response = $controller->out_room(\Illuminate\Http\Request::create('/', 'POST', ['owner_id' => $owner->id, 'user_id' => $shielded->id]));

        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_the_user_card_has_no_room_for_a_hidden_owner_and_has_one_for_an_open_owner(): void
    {
        [$hiddenOwner, $openOwner] = $this->twoRooms();
        // the card's `room` is the room the user is in now: each owner sits in his own
        foreach ([$hiddenOwner, $openOwner] as $owner) {
            DB::table('users')->where('id', $owner->id)->update(['now_room_uid' => Room::query()->where('uid', $owner->id)->value('id')]);
        }
        $hiddenOwner = $hiddenOwner->fresh();
        $openOwner = $openOwner->fresh();
        $card = fn (User $u) => json_decode(json_encode((new \App\Http\Resources\Api\V1\UserResource($u->load(['packs', 'eligiblePacks', 'room'])))->resolve(request())), true);

        $this->assertEmpty($card($hiddenOwner)['room'], 'a hidden owner shows no room on his card');
        $this->assertNotEmpty($card($openOwner)['room'], 'an open owner shows his room');
    }

    public function test_the_room_user_resource_says_kick_and_ban_protected_for_the_holder_only(): void
    {
        $shield = $this->vipUser(9);
        $banOnly = $this->vipUser(15);
        $flags = fn (User $u) => (new \Modules\VoiceRooms\Http\Resources\Api\V1\RoomUserResource($u))->toArray(request());

        $this->assertTrue($flags($shield)['kick_protected']);
        $this->assertTrue($flags($shield)['ban_protected'], 'kick protection covers a ban');
        $this->assertTrue($flags($banOnly)['ban_protected']);
        $this->assertFalse($flags($banOnly)['kick_protected']);
        $this->assertFalse($flags($this->makeUser())['ban_protected']);
    }
}
