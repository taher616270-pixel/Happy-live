<?php

namespace Tests\Feature\Media;

use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * UserResource asked for the size 'thumbnail', so it looked for avatars/versions/x_thumbnail.webp while
 * OptimizeMediaJob writes x_thumb.webp: the API always answered the original. Same naming as the room cards.
 */
class UserResourceAsksForTheThumbTheJobWritesTest extends TestCase
{
    use DatabaseTransactions;

    private function avatarThumbOf(string $avatar): string
    {
        $user = User::factory()->create();
        $user->setAttribute('avatar', $avatar);

        return (new UserResource($user))->toArray(Request::create('/'))['avatar']['thumbnail'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.default' => 'public', 'filesystems.disks.public.url' => 'http://localhost/storage']);
        Storage::fake('public');
        // the picture part is the profile feature's; where it is not installed the test answers for it
        \App\Support\UserPayload::register('avatar', 'profile', fn ($user) => $user->getAttributes()['avatar'] ?? null);
        $this->beforeApplicationDestroyed(fn () => \App\Support\UserPayload::flush());
    }

    public function test_the_thumb_the_job_wrote_is_the_one_the_user_card_gives(): void
    {
        Storage::disk('public')->put('avatars/versions/pic1_thumb.webp', 'w');

        $this->assertStringEndsWith('/avatars/versions/pic1_thumb.webp', $this->avatarThumbOf('avatars/pic1.webp'));
    }

    public function test_a_picture_with_no_thumb_gives_the_original(): void
    {
        $this->assertStringEndsWith('/avatars/plain.webp', $this->avatarThumbOf('avatars/plain.webp'));
    }
}
