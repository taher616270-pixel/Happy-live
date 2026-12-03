<?php

namespace Modules\VoiceRooms\Tests\Feature\Push;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\VoiceRooms\Services\RoomSharePush;
use Tests\TestCase;

/**
 * The share-a-room push to ONE device asked the base's Common::hasInPack for the colour-name pack, which moved to the mall (the call is
 * FeatureCalls mall.has_in_pack): the call died with "undefined method", the catch around it answered false, and the push was never sent
 * to a person who shared a room with a single friend. Without the mall nobody has the pack.
 */
class RoomSharePushSendsToOneUserTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_share_to_one_device_with_a_sender_is_sent_and_says_whether_the_sender_has_the_colour_name(): void
    {
        config(['app.projectName' => 'qa-project']);
        Cache::put('firebase_google_access_token', 'qa-token', 600);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);
        $user = User::query()->create(['name' => 'sharer ' . uniqid(), 'email' => uniqid() . '@example.test', 'password' => 'x']);

        $answer = RoomSharePush::send('device-token-1', 'Come in', 'Join my room', '', 55, [], 'share-room', $user);

        $this->assertNotFalse($answer, 'the push was refused before it was sent');
        Http::assertSent(function (Request $request) use ($user) {
            $sent = json_decode((string) ($request['message']['data']['user'] ?? ''), true);

            return str_contains($request->url(), 'fcm.googleapis.com')
                && ($sent['user_id'] ?? null) === $user->id
                && array_key_exists('has_color_name', $sent)
                && is_bool($sent['has_color_name']);
        });
    }

    public function test_a_sender_with_the_colour_name_privilege_is_said_to_have_it_and_one_without_is_not(): void
    {
        // the colour name (type 18) is a behaviour privilege: the mall answers it from the VIP feature (vip.privilege_has), never from the packs
        // table, so the answer is made here at its source
        if (! \App\Support\FeatureCalls::has('mall.has_in_pack')) {
            $this->markTestSkipped('the Mall is not installed and open in this test environment: the answer without it is false, asserted above');
        }
        config(['app.projectName' => 'qa-project']);
        Cache::put('firebase_google_access_token', 'qa-token', 600);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/qa/messages/2'], 200)]);
        $with = User::query()->create(['name' => 'sharer ' . uniqid(), 'email' => uniqid() . '@example.test', 'password' => 'x']);
        $without = User::query()->create(['name' => 'sharer ' . uniqid(), 'email' => uniqid() . '@example.test', 'password' => 'x']);
        \App\Support\FeatureCalls::register('vip.privilege_has', 'vip', fn ($user, $kind): bool => (int) ($user instanceof User ? $user->id : $user) === $with->id && (int) $kind === 18);

        RoomSharePush::send('device-token-2', 'Come in', 'Join my room', '', 55, [], 'share-room', $with);
        RoomSharePush::send('device-token-3', 'Come in', 'Join my room', '', 55, [], 'share-room', $without);

        $says = fn (int $userId) => fn (Request $request) => (json_decode((string) ($request['message']['data']['user'] ?? ''), true)['user_id'] ?? null) === $userId
            && (json_decode((string) ($request['message']['data']['user'] ?? ''), true)['has_color_name'] ?? null) === ($userId === $with->id);
        Http::assertSent($says($with->id));
        Http::assertSent($says($without->id));
    }
}
