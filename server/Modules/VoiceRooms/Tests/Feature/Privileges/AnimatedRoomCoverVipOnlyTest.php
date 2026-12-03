<?php

namespace Modules\VoiceRooms\Tests\Feature\Privileges;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Entities\Room;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 2026-11-16: no picture that moves unless the person holds the VIP privilege 22. The room cover was the one place that still
 * took a gif from anybody (create: mimes:...,gif; edit: nothing). The files are the profile's real fixtures; the rule reads their bytes.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Mall')]
#[\PHPUnit\Framework\Attributes\Group('needs:Profile')]
#[\PHPUnit\Framework\Attributes\Group('needs:Vip')]
class AnimatedRoomCoverVipOnlyTest extends RegressionTestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Profile', 'Vip', 'Mall');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function cover(string $fixture): UploadedFile
    {
        $copy = sys_get_temp_dir() . '/roomcover_' . uniqid() . '.bin';
        copy(base_path('Modules/Profile/Tests/Fixtures/animated-picture/' . $fixture), $copy);

        // every file is called a .png with an image/png mime: the name and the mime the client sends change nothing
        return new UploadedFile($copy, 'cover.png', 'image/png', null, true);
    }

    private function vip(int $userId): void
    {
        $this->grantBehaviourByVip($userId, [22]);
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => 22, 'get_type' => 4, 'target_id' => null, 'num' => 1, 'use_num' => 1,
            'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function moving(): array
    {
        return ['two-frames.gif' => ['two-frames.gif'], 'animated.webp' => ['animated.webp']];
    }

    /** @dataProvider moving */
    public function test_a_free_user_cannot_create_a_room_with_a_moving_cover(string $fixture): void
    {
        $user = $this->makeUser();
        Sanctum::actingAs($user);

        $res = $this->post('/api/rooms/create', ['room_cover' => $this->cover($fixture)], ['Accept' => 'application/json']);

        $res->assertStatus(422);
        $this->assertSame(__('voicerooms::api_responses.animated_cover'), $res->json('message'));
        $this->assertSame(0, Room::where('uid', $user->id)->count());
    }

    /** @dataProvider moving */
    public function test_a_holder_of_22_is_not_stopped_by_the_gate_on_create(string $fixture): void
    {
        $user = $this->makeUser();
        $this->vip($user->id);
        Sanctum::actingAs($user);

        $res = $this->post('/api/rooms/create', ['room_cover' => $this->cover($fixture)], ['Accept' => 'application/json']);

        $this->assertNotSame(__('voicerooms::api_responses.animated_cover'), $res->json('message'));
    }

    public function test_a_still_cover_is_not_stopped_by_the_gate(): void
    {
        $user = $this->makeUser();
        Sanctum::actingAs($user);

        $res = $this->post('/api/rooms/create', ['room_cover' => $this->cover('static.png')], ['Accept' => 'application/json']);

        $this->assertNotSame(__('voicerooms::api_responses.animated_cover'), $res->json('message'));
    }

    /** @dataProvider moving */
    public function test_editing_a_room_follows_the_same_rule(string $fixture): void
    {
        $user = $this->makeUser();
        $id = DB::table('rooms')->insertGetId([
            'uid' => $user->id, 'mode' => 1, 'room_pass' => 'x', 'type' => 'audio', 'room_status' => 1, 'room_cover' => 'rooms/old.png',
            'numid' => random_int(1000000, 9000000), 'room_name' => 'T ' . uniqid(),
            'muted_users' => '', 'writing_disabled' => 0, 'is_pk_custom' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $room = Room::find($id);
        Sanctum::actingAs($user);

        $res = $this->post('/api/rooms/' . $user->id . '/edit', ['room_cover' => $this->cover($fixture)], ['Accept' => 'application/json']);

        $this->assertSame(__('voicerooms::api_responses.animated_cover'), $res->json('message'));
        $this->assertSame('rooms/old.png', $room->fresh()->room_cover);
    }

    /** @dataProvider moving */
    public function test_a_holder_of_22_is_not_stopped_by_the_gate_on_edit(string $fixture): void
    {
        $user = $this->makeUser();
        $this->vip($user->id);
        DB::table('rooms')->insert([
            'uid' => $user->id, 'mode' => 1, 'room_pass' => 'x', 'type' => 'audio', 'room_status' => 1, 'room_cover' => 'rooms/old.png',
            'numid' => random_int(1000000, 9000000), 'room_name' => 'T ' . uniqid(),
            'muted_users' => '', 'writing_disabled' => 0, 'is_pk_custom' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($user);

        $res = $this->post('/api/rooms/' . $user->id . '/edit', ['room_cover' => $this->cover($fixture)], ['Accept' => 'application/json']);

        $this->assertNotSame(__('voicerooms::api_responses.animated_cover'), $res->json('message'), 'a holder of 22 passes the gate on the edit route');
        $this->assertNotSame('Room not found', $res->json('message'), 'the request reached the room (the control is real)');
    }
}
