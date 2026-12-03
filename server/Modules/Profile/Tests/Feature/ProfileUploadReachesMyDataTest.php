<?php

namespace Modules\Profile\Tests\Feature;

use App\Helpers\Common;
use App\Jobs\ConvertImageToWebPJob;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Entities\Profile;
use Tests\TestCase;

/**
 * The owner posted a photo, a cover and a bio from the app and saw none of them: the user (id 1) had no profiles row. The whole way is walked here:
 * POST profile/update with the three, then GET my-data, for a user that has no profile row (a server that had users before the profile was
 * installed) and for one that has.
 */
class ProfileUploadReachesMyDataTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Storage::fake(Common::webDisk());
        Queue::fake([ConvertImageToWebPJob::class]);
    }

    private function walk(User $me): array
    {
        Sanctum::actingAs($me);

        $this->post('api/profile/update', [
            'name' => 'With Photo',
            'bio' => 'My short bio',
            'image' => UploadedFile::fake()->image('me.png', 200, 200),
            'new_multi_image' => [UploadedFile::fake()->image('cover.png', 400, 200)],
        ], ['Accept' => 'application/json'])->assertOk();

        return $this->getJson('api/my-data')->assertOk()->json('data');
    }

    public function test_a_user_without_a_profile_row_gets_one_and_sees_photo_cover_and_bio(): void
    {
        $me = User::factory()->create();
        DB::table('profiles')->where('user_id', $me->id)->delete();
        $this->assertSame(0, Profile::where('user_id', $me->id)->count());

        $data = $this->walk($me);

        $this->assertSame(1, Profile::where('user_id', $me->id)->count());
        $this->assertNotEmpty($data['profile']['image'] ?? null, 'the photo');
        $this->assertSame('My short bio', $data['bio']);
        $this->assertNotEmpty($data['multi_images'] ?? null, 'the cover');
    }

    public function test_a_user_with_a_profile_row_sees_them_too(): void
    {
        $me = User::factory()->create();
        Profile::firstOrCreate(['user_id' => $me->id]);

        $data = $this->walk($me);

        $this->assertNotEmpty($data['profile']['image'] ?? null);
        $this->assertSame('My short bio', $data['bio']);
        $this->assertSame(1, Profile::where('user_id', $me->id)->count());
    }

    public function test_the_profile_card_carries_the_day_the_account_was_made(): void
    {
        $me = User::factory()->create(['created_at' => '2025-03-04 10:00:00']);
        Profile::firstOrCreate(['user_id' => $me->id]);
        Sanctum::actingAs($me);

        $this->assertSame('2025-03-04', $this->getJson('api/my-data')->assertOk()->json('data.profile.joined_at'));
    }
}
