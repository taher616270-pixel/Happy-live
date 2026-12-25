<?php

namespace Modules\VoiceRooms\Tests\Feature\Privileges;

use Modules\Mall\Enums\WareKind;
use Modules\Mall\Enums\WareType;
use App\Helpers\Common;
use Modules\Mall\Support\UserPackHelper;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomVisitor;
use App\Models\User;
use Modules\Vip\Services\PrivilegeGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Services\Api\VipService;
use Tests\Feature\Regression\RegressionTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * A behaviour privilege (kick / ban protection, hidden visits, hidden last seen,
 * hidden country, coloured name, animated avatar) is a flag on a VIP level, asked of ONE gate from every path.
 *
 * Each path is driven with the user who holds the flag through his LEVEL (vip_prev) and no pack at all - the shape the
 * old code never saw - and with the user who holds nothing.
 */
#[Group('needs:Mall')]
#[Group('needs:Vip')]
class PrivilegeGateTest extends RegressionTestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall', 'Vip');

        $this->assertTrue(Schema::hasColumn('vip_privileges', 'color'), 'vip_privileges.color is missing: run the pending migrations on the test database');
    }

    // ---------------------------------------------------------------- fixtures

    private function privilegeId(int $type, ?string $color = null): int
    {
        $existing = DB::table('vip_privileges')->where('type', $type)->value('id');
        if ($existing) {
            DB::table('vip_privileges')->where('id', $existing)->update(['color' => $color]);

            return (int) $existing;
        }

        return (int) DB::table('vip_privileges')->insertGetId([
            'name' => 'P' . $type, 'title' => 't', 'img1' => 'a.png', 'img2' => 'b.png',
            'type' => $type, 'color' => $color, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** a VIP level that carries these behaviour types, and a user who holds it */
    private function vipUser(array $types, array $user = [], ?string $color = null, array $membership = []): User
    {
        // a level no row holds yet: o_vips.level is unique, and a random pick could meet one already there
        $level = max(100, (int) DB::table('o_vips')->max('level') + 1);
        $vipId = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'L' . $level, 'img' => 'q.png', 'price' => 1, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($types as $type) {
            DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $this->privilegeId($type, $type === 18 ? $color : null)]);
        }

        $holder = $this->makeUser($user);
        DB::table('users_vips')->insert($membership + [
            'user_id' => $holder->id, 'vip_id' => $vipId, 'level' => $level, 'is_used' => 1, 'expire' => time() + 86400 * 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $holder->fresh();
    }

    private function gate(): PrivilegeGate
    {
        return new PrivilegeGate();
    }

    private function room(User $owner): Room
    {
        return Room::create([
            'uid' => $owner->id, 'numid' => \Modules\VoiceRooms\Helpers\RoomHelper::generateUniqueNumid(), 'room_name' => 'T735-' . uniqid(),
            'room_status' => 1, 'type' => 'audio', 'room_type' => '', 'pin' => 1,
        ]);
    }

    private function legacyPack(User $user, int $type, int $used, int $expire = 0, ?int $wareColor = null, array $extra = []): void
    {
        $targetId = 0;
        if ($wareColor !== null) {
            $targetId = (int) DB::table('wares')->insertGetId([
                'name' => 'QA-GATE-ware', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1,
                'expire' => 9, 'num' => 1, 'color' => sprintf('#%06x', $wareColor), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('packs')->insert($extra + [
            'user_id' => $user->id, 'type' => $type, 'is_used' => $used, 'expire' => $expire, 'get_type' => 4, 'target_id' => $targetId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------- the gate itself

    public function test_a_behaviour_type_is_a_behaviour_and_a_wearable_is_an_item(): void
    {
        foreach ([9, 13, 14, 15, 17, 18, 19, 20, 22] as $type) {
            $this->assertSame(WareKind::Behaviour, WareType::from($type)->kind(), "type {$type}");
        }
        foreach ([4, 5, 6, 10, 12, 28] as $type) {
            $this->assertSame(WareKind::Item, WareType::from($type)->kind(), "type {$type}");
        }
        $this->assertSame([9, 13, 14, 15, 17, 18, 19, 20, 22], WareType::behaviourTypes());
    }

    public function test_a_level_that_carries_the_flag_holds_it_and_one_that_does_not_does_not(): void
    {
        $holder = $this->vipUser([13, 20]);
        $other = $this->makeUser();

        $gate = $this->gate();
        $this->assertTrue($gate->has($holder, WareType::HideCountry));
        $this->assertTrue($gate->has($holder, 20));
        $this->assertFalse($gate->has($holder, WareType::HideProfileVisits), 'the level does not carry 19');
        $this->assertFalse($gate->has($other, WareType::HideCountry));
        $this->assertFalse($gate->has(null, WareType::HideCountry));
    }

    public function test_an_expired_unused_or_deleted_membership_holds_nothing(): void
    {
        $this->assertFalse($this->gate()->has($this->vipUser([13], [], null, ['expire' => time() - 10]), 13), 'expired');
        $this->assertFalse($this->gate()->has($this->vipUser([13], [], null, ['is_used' => 0]), 13), 'not in use');
        $this->assertFalse($this->gate()->has($this->vipUser([13], [], null, ['deleted_at' => now()]), 13), 'deleted');
        $this->assertTrue($this->gate()->has($this->vipUser([13], [], null, ['expire' => 0]), 13), 'expire 0 is a permanent membership');
    }

    public function test_a_pack_granted_before_behaviours_lost_theirs_holds_nothing_since_phase_3(): void
    {
        // nobody gets a privilege without a VIP: the old behaviour packs are no longer read
        $old = $this->makeUser();
        $this->legacyPack($old, 13, 1);
        $this->assertFalse($this->gate()->has($old, 13), 'an old pack in use, no VIP: nothing');

        $hidden = $this->makeUser();
        $this->legacyPack($hidden, 13, 1);
        $this->assertFalse($this->gate()->has($hidden, 13));

        $withVip = $this->vipUser([13]);
        $this->legacyPack($withVip, 13, 0);
        $this->assertTrue($this->gate()->has($withVip, 13), 'the VIP level carries it, whatever the old pack says');
    }
    public function test_a_legacy_coloured_name_pack_gives_no_colour_since_phase_3(): void
    {
        $user = $this->makeUser();
        $this->legacyPack($user, 18, 1, 0, 0xFF8800);

        $this->assertSame('', $this->gate()->color($user, 18));
        $this->assertSame('', UserPackHelper::getColorName($user));
    }
    public function test_no_pack_gives_a_colour_the_level_does_not(): void
    {
        $user = $this->vipUser([18]);   // his live level carries 18 with no colour
        $this->legacyPack($user, 18, 1, 0, 0xFF8800, ['deleted_at' => now()]);
        $this->assertSame('', $this->gate()->color($user, 18), 'a deleted pack');

        $this->legacyPack($user, 18, 1, 0, 0x0000FF);
        $this->assertSame('', $this->gate()->color($user, 18), 'a live old pack no longer gives a colour either: only the level does');
    }
    public function test_the_rooms_own_four_privileges_are_held_through_the_level_that_carries_them(): void
    {
        // the rooms register 9, 15, 16 and 17 (VoiceRoomsServiceProvider::registerVipPrivileges): a level that carries one holds it, any other holds nothing
        $gate = $this->gate();
        foreach ([9, 15, 16, 17] as $type) {
            $this->assertTrue($gate->has($this->vipUser([$type]), $type), "type {$type}");
            $this->assertFalse($gate->has($this->makeUser(), $type), "no level, type {$type}");
        }
    }

    public function test_preloading_a_crowd_costs_a_fixed_number_of_queries_and_answers_exactly_like_asking_one_by_one(): void
    {
        $crowd = [];
        for ($i = 0; $i < 12; $i++) {
            $crowd[] = match ($i % 4) {
                0 => $this->vipUser([13, 19]),
                1 => $this->makeUser(),
                2 => (function () {
                    $u = $this->makeUser();
                    $this->legacyPack($u, 19, 1);

                    return $u;
                })(),
                default => $this->vipUser([20], [], null, ['expire' => time() - 10]),
            };
        }
        $ids = array_map(fn ($u) => $u->id, $crowd);

        $oneByOne = $this->gate();
        $expected = [];
        foreach ($ids as $id) {
            foreach ([13, 19, 20] as $type) {
                $expected[$id][$type] = $oneByOne->hasForId($id, $type);
            }
        }

        $preloaded = $this->gate();
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $preloaded->preload($ids);
        $afterPreload = $queries;
        foreach ($ids as $id) {
            foreach ([13, 19, 20] as $type) {
                $this->assertSame($expected[$id][$type], $preloaded->hasForId($id, $type), "user {$id} type {$type}");
            }
        }

        $this->assertLessThanOrEqual(4, $afterPreload, 'the whole crowd is loaded in a fixed number of queries');
        $this->assertSame($afterPreload, $queries, 'asking afterwards costs nothing');
        $this->assertSame(12, count($ids));
    }

    public function test_the_coloured_name_comes_from_the_level_and_is_empty_without_it(): void
    {
        $holder = $this->vipUser([18], [], '#FF8800');

        $this->assertSame('#FF8800', $this->gate()->color($holder, 18));
        $this->assertSame('#FF8800', UserPackHelper::getColorName($holder), 'every reader of the name colour goes through the gate');
        $this->assertSame('', UserPackHelper::getColorName($this->makeUser()));
        $this->assertSame('', $this->gate()->color($this->vipUser([9]), 18), 'a level without 18 has no colour');
    }

    // ---------------------------------------------------------------- kick / ban

    public function test_a_kick_a_ban_and_a_block_are_refused_for_a_holder_of_the_protections_and_not_for_anyone_else(): void
    {
        $owner = $this->makeUser();
        $room = $this->room($owner);
        $kickShield = $this->vipUser([9]);
        $banShield = $this->vipUser([15]);
        $plain = $this->makeUser();
        foreach ([$kickShield, $banShield, $plain] as $u) {
            RoomVisitor::create(['room_id' => $room->id, 'user_id' => $u->id]);
        }
        Sanctum::actingAs($owner);
        $kick = fn (User $u, string $type) => $this->postJson('/api/rooms/kick_out_of_room', ['room_id' => $room->id, 'user_id' => $u->id, 'type' => $type, 'minutes' => 5]);

        $this->assertSame(422, $kick($kickShield, 'kick')->getStatusCode(), 'kick protection refuses a kick');
        $this->assertSame(422, $kick($kickShield, 'ban')->getStatusCode(), 'kick protection covers a ban too');
        $this->assertSame(422, $kick($banShield, 'ban')->getStatusCode(), 'ban protection refuses a ban');
        $this->assertSame(422, $this->postJson('/api/rooms/add-block', ['room_id' => $room->id, 'user_id' => $banShield->id])->getStatusCode());
        $this->assertNotSame(422, $kick($banShield, 'kick')->getStatusCode(), 'ban protection alone does not stop a kick');
        $this->assertNotSame(422, $kick($plain, 'kick')->getStatusCode(), 'nobody else is protected');
        $this->assertNotSame(422, $kick($plain, 'ban')->getStatusCode());
    }

    public function test_the_protections_do_nothing_while_the_kinds_are_not_registered(): void
    {
        foreach ([9, 15] as $kind) {
            \App\Admin\Support\PanelSlots::forget(\Modules\Vip\Support\Privileges\PrivilegeKinds::PLACE, (string) $kind);
        }
        try {
            $this->assertFalse(\Modules\VoiceRooms\Support\VipRoomPrivileges::kickProtected($this->vipUser([9])->id));
            $this->assertFalse(\Modules\VoiceRooms\Support\VipRoomPrivileges::banProtected($this->vipUser([15, 9])->id));
        } finally {
            \Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider::registerVipPrivileges();
        }
    }

    public function test_the_store_reader_of_a_behaviour_answers_from_the_level_not_from_a_pack(): void
    {
        $holder = $this->vipUser([9]);
        $this->legacyPack($holder = $this->makeUser(), 9, 1);

        $this->assertFalse(\Modules\Mall\Services\Packs\PackAccessService::pack_get(9, $holder->id), 'a pack alone protects nobody');
        $this->assertTrue(\Modules\Mall\Services\Packs\PackAccessService::pack_get(9, $this->vipUser([9])->id), 'the level does');
    }

    public function test_a_room_user_says_kick_and_ban_protected_for_the_holder_and_not_for_a_plain_user(): void
    {
        $shield = $this->vipUser([15, 9]);
        $banOnly = $this->vipUser([15]);

        $resource = (new \Modules\VoiceRooms\Http\Resources\Api\V1\RoomVisitorsResource($shield))->toArray(request());
        $this->assertTrue($resource['ban_protected']);
        $this->assertTrue($resource['kick_protected']);
        $resource = (new \Modules\VoiceRooms\Http\Resources\Api\V1\RoomVisitorsResource($banOnly))->toArray(request());
        $this->assertTrue($resource['ban_protected']);
        $this->assertFalse($resource['kick_protected']);
        $resource = (new \Modules\VoiceRooms\Http\Resources\Api\V1\RoomVisitorsResource($this->makeUser()))->toArray(request());
        $this->assertFalse($resource['ban_protected']);
        $this->assertFalse($resource['kick_protected']);
    }

    // ---------------------------------------------------------------- visits

    public function test_the_visitor_who_holds_hidden_visits_leaves_no_trace_and_the_profile_owner_holding_it_does_not_hide_others(): void
    {
        $service = app(\App\Services\UserService::class);
        $hider = $this->vipUser([19]);
        $plain = $this->makeUser();
        $target = $this->makeUser();
        $targetWithFlag = $this->vipUser([19]);

        $service->vTwoshowUser($target->id, $hider, request(), true);
        $this->assertSame(0, DB::table('profile_visitors')->where('user_id', $target->id)->count(), 'the hider visited and left no trace');

        $service->vTwoshowUser($targetWithFlag->id, $plain, request(), true);
        $this->assertSame(1, DB::table('profile_visitors')->where('user_id', $targetWithFlag->id)->count(), 'v2 used to ask the profile owner, not the visitor');

        $service->vTwoshowUser($target->id, $plain, request(), true);
        $this->assertSame(1, DB::table('profile_visitors')->where('user_id', $target->id)->count());
    }

    public function test_the_visit_job_and_the_v1_profile_skip_a_hidden_visitor(): void
    {
        $hider = $this->vipUser([19]);
        $target = $this->makeUser();

        (new \Modules\Profile\Social\Jobs\UserVisitJob($target->id, $hider->id))->handle();
        $this->assertSame(0, DB::table('profile_visitors')->where('user_id', $target->id)->count());

        $this->assertTrue(\Modules\Mall\Services\Packs\PackAccessService::checkPackPrev($hider->id, 19));
        $this->assertFalse(\Modules\Mall\Services\Packs\PackAccessService::checkPackPrev($target->id, 19));
    }

    // ---------------------------------------------------------------- the flags in the API

    public function test_last_active_hidden_reads_type_20_and_visit_hidden_type_19_in_both_resources(): void
    {
        $seen = $this->vipUser([20]);
        $visits = $this->vipUser([19]);
        $request = request();

        foreach ([\App\Http\Resources\Api\V1\UserResource::class, \App\Http\Resources\Api\V2\UserResource::class] as $class) {
            $a = (new $class($seen->load(['packs', 'eligiblePacks'])))->resolve($request);
            $b = (new $class($visits->load(['packs', 'eligiblePacks'])))->resolve($request);
            $this->assertTrue($a['last_active_hidden'], "{$class}: 20 hides the last seen");
            $this->assertFalse($a['visit_hidden'], $class);
            $this->assertFalse($b['last_active_hidden'], "{$class}: 19 does not hide the last seen (it read 19 before)");
            $this->assertTrue($b['visit_hidden'], $class);
        }
    }

    public function test_hide_country_and_coloured_name_and_anti_ban_flags_follow_the_level(): void
    {
        $holder = $this->vipUser([13, 18, 15], [], '#00AAFF');
        $resource = (new \App\Http\Resources\Api\V1\UserResource($holder->load(['packs', 'eligiblePacks'])))->resolve(request());

        $this->assertTrue($resource['country_hidden']);
        $this->assertTrue($resource['has_color_name']);
        $this->assertTrue($resource['has_anti_ban']);
        $this->assertSame('#00AAFF', $resource['vip']['colored_name']);
        $this->assertEquals((object) [], $resource['country']);
    }

    public function test_the_animated_avatar_gate_reads_the_level(): void
    {
        $this->assertTrue(\App\Support\FeatureCalls::call('mall.has_in_pack', false, $this->vipUser([22])->id, 22, false));
        $this->assertFalse(\App\Support\FeatureCalls::call('mall.has_in_pack', false, $this->makeUser()->id, 22, false));
    }

    // ---------------------------------------------------------------- the list

    public function test_the_rooms_four_privileges_are_offered_in_the_privilege_list(): void
    {
        foreach ([9, 15, 16, 17] as $type) {
            $this->privilegeId($type);
        }
        $user = $this->makeUser();

        $types = app(VipService::class)->vipUserList($user->id)['all_privileges']->pluck('type')->map(fn ($t) => (int) $t)->all();

        foreach ([9, 15, 16, 17] as $type) {
            $this->assertContains($type, $types, "type {$type}");
        }
    }
}
