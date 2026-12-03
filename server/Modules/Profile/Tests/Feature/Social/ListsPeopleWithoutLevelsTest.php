<?php

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use App\Support\UserExtensions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Profile\Social\Http\Resources\UserRelationsResource;
use Modules\Profile\Social\Http\Resources\UserVisitorResource;
use Tests\TestCase;

/**
 * The people lists (following, followers, friends, visitors) draw two level badges through a method the Levels feature adds to the user. A server that does not
 * have Levels has no such method: the lists threw a BadMethodCallException instead of showing the person without badges.
 */
class ListsPeopleWithoutLevelsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_person_of_the_lists_is_drawn_without_badges_when_the_levels_feature_added_nothing(): void
    {
        // what a server without Levels looks like: nobody registered the user method (each test boots the app again, which registers the installed features' again)
        UserExtensions::flush();
        $this->assertFalse(UserExtensions::hasMethod('getImageReceiverOrSender'));
        $person = User::factory()->create();

        foreach ([UserRelationsResource::class, UserVisitorResource::class] as $class) {
            $class::clear();
            $row = (new $class(User::with(['followPacks', 'ware', 'packs.ware'])->find($person->id)))->resolve(request());

            $this->assertSame(['receiver_img' => '', 'sender_img' => '', 'sender_level' => 0, 'receiver_level' => 0], array_intersect_key($row['level'], array_flip(['receiver_img', 'sender_img', 'sender_level', 'receiver_level'])), $class);
        }
    }

    public function test_with_a_feature_that_adds_the_badge_method_the_badges_are_still_drawn(): void
    {
        UserExtensions::flush();
        UserExtensions::method('getImageReceiverOrSender', fn (User $u, $name, $type) => (object) ['img' => "badge-{$type}.png"], 'test');
        $person = User::factory()->create();
        UserRelationsResource::clear();

        $row = (new UserRelationsResource(User::find($person->id)))->resolve(request());

        $this->assertSame('badge-1.png', $row['level']['receiver_img']);
        $this->assertSame('badge-2.png', $row['level']['sender_img']);
    }
}
