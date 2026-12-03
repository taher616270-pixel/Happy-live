<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use App\Models\User;
use App\Support\UserExtensions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomUserResource;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomVisitorsResource;
use Tests\TestCase;

/**
 * The room's people (the users of a room and its visitors) draw two level badges through a method the Levels feature adds to the user. A server that has the
 * rooms and not Levels has no such method: both resources threw a BadMethodCallException instead of showing the person without badges and at level 0.
 */
class RoomPeopleWithoutLevelsTest extends TestCase
{
    use DatabaseTransactions;

    private const CLASSES = [RoomUserResource::class, RoomVisitorsResource::class];

    private function row(string $class, int $userId): array
    {
        $class::$vipsReceivedImages = null;
        $class::$vipsSenderImages = null;

        return (new $class(User::find($userId)))->resolve(request());
    }

    public function test_a_person_of_the_room_is_drawn_without_badges_and_at_level_zero_when_the_levels_feature_added_nothing(): void
    {
        // what a server without Levels looks like: nobody registered the user method (each test boots the app again, which registers the installed features' again)
        UserExtensions::flush();
        $this->assertFalse(UserExtensions::hasMethod('getImageReceiverOrSender'));
        $person = User::factory()->create();

        foreach (self::CLASSES as $class) {
            $level = $this->row($class, $person->id)['level'];

            $this->assertSame('', $level['receiver_img'], $class);
            $this->assertSame('', $level['sender_img'], $class);
            $this->assertSame(0, $level['sender_level'], $class);
            $this->assertSame(0, $level['receiver_level'], $class);
        }
    }

    public function test_with_a_feature_that_adds_the_badge_method_the_badges_are_still_drawn(): void
    {
        UserExtensions::flush();
        UserExtensions::method('getImageReceiverOrSender', fn (User $u, $name, $type) => (object) ['img' => "badge-{$type}.png"], 'test');
        $person = User::factory()->create();

        foreach (self::CLASSES as $class) {
            $level = $this->row($class, $person->id)['level'];

            $this->assertSame('badge-1.png', $level['receiver_img'], $class);
            $this->assertSame('badge-2.png', $level['sender_img'], $class);
        }
    }

    public function test_a_visitor_who_only_sent_gifts_shows_the_sender_badge_when_the_received_badges_are_empty(): void
    {
        // the page's badges are loaded once by the controller: nobody on the page has a received level, one visitor has a sender level
        $person = User::factory()->create();
        $user = User::find($person->id);
        $user->total_sender_level = 3;
        $user->total_received_level = 0;

        RoomVisitorsResource::initializeData(collect([(object) ['level' => 3, 'img' => 'sender-3.png']]), collect(), [], 0);
        try {
            $level = (new RoomVisitorsResource($user))->resolve(request())['level'];
        } finally {
            RoomVisitorsResource::clear();
        }

        $this->assertSame('sender-3.png', $level['sender_img'], 'the sender badge is looked up in the sender badges, not gated on the received ones');
        $this->assertSame('', $level['receiver_img']);
        $this->assertSame(3, $level['sender_level']);
    }

    public function test_a_room_user_who_only_sent_gifts_shows_the_sender_badge_when_the_received_badges_are_empty(): void
    {
        $person = User::factory()->create();
        $user = User::find($person->id);
        $user->total_sender_level = 3;
        $user->total_received_level = 0;

        RoomUserResource::initializeData(collect(), collect([(object) ['level' => 3, 'img' => 'sender-3.png']]));
        try {
            $level = (new RoomUserResource($user))->resolve(request())['level'];
        } finally {
            RoomUserResource::clear();
        }

        $this->assertSame('sender-3.png', $level['sender_img']);
        $this->assertSame('', $level['receiver_img']);
    }
}
