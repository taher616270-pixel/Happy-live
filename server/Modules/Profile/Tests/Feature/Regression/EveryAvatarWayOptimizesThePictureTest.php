<?php

namespace Modules\Profile\Tests\Feature\Regression;

use App\Helpers\Common;
use App\Jobs\OptimizeMediaJob;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Profile\Entities\Profile;
use Modules\Profile\Http\Requests\ProfileRequest;
use Modules\Profile\Services\ProfileAvatarStore;
use Modules\Profile\Services\ProfilePicture;
use Modules\Profile\Services\ProfileService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * 19 avatars on appgo-test were PNGs with no _thumb: the sign-up upload, the sign-up from an https address and the photo posted with a user save
 * stored the file and never asked the queue for the thumb, so the app downloaded the full picture everywhere (only profile/update did).
 * Each way here saves a PNG and the optimise job must be queued for that file, for that profile row, on the optimisation queue.
 */
class EveryAvatarWayOptimizesThePictureTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Common::webDisk());
        Queue::fake();
    }

    private function png(): UploadedFile
    {
        $copy = sys_get_temp_dir() . '/avopt_' . uniqid() . '.bin';
        copy(__DIR__ . '/../../Fixtures/animated-picture/static.png', $copy);

        return new UploadedFile($copy, 'me.png', 'image/png', null, true);
    }

    private function assertQueuedFor(string $path, string $folder, int $profileId): void
    {
        Queue::assertPushed(OptimizeMediaJob::class, 1);
        Queue::assertPushed(OptimizeMediaJob::class, fn (OptimizeMediaJob $j) => $j->storagePath === $path
            && $j->folder === $folder
            && $j->context === 'avatar'
            && $j->modelClass === Profile::class
            && $j->modelId === $profileId
            && $j->column === 'avatar'
            && $j->queue === 'optimization-images'
            // the fake queue does not hold a job back for a commit, so the flag is what proves a rolled back save leaves no job
            && $j->afterCommit === true);
    }

    public function test_the_sign_up_upload_queues_the_job(): void
    {
        $user = $this->makeUser();
        $profile = app(ProfileAvatarStore::class)->store(['image' => $this->png()], [], $user);

        $this->assertNotNull($profile);
        $this->assertStringStartsWith('profile/', $profile->avatar);
        $this->assertQueuedFor($profile->avatar, 'profile', $profile->id);
    }

    public function test_the_sign_up_from_an_https_address_queues_the_job(): void
    {
        $host = 'storage.googleapis.com';
        if (gethostbyname($host) === $host) {
            $this->markTestSkipped('no DNS in this environment; UrlValidator resolves the host for real');
        }
        Http::fake([$host . '/*' => Http::response(file_get_contents(__DIR__ . '/../../Fixtures/animated-picture/static.png'), 200, ['Content-Type' => 'image/png'])]);

        $user = $this->makeUser();
        $profile = app(ProfileAvatarStore::class)->store(['image' => 'https://' . $host . '/qa/a-' . uniqid() . '.png'], [], $user);

        $this->assertNotNull($profile);
        $this->assertStringEndsWith('.png', $profile->avatar);
        $this->assertQueuedFor($profile->avatar, 'avatars', $profile->id);
    }

    public function test_a_photo_posted_with_a_user_save_queues_the_job(): void
    {
        $user = $this->makeUser();
        $profile = Profile::firstOrCreate(['user_id' => $user->id]);
        app()->instance('request', Request::create('/x', 'POST', [], [], ['photo' => $this->png()]));

        ProfilePicture::storePostedPhoto($user);

        $profile->refresh();
        $this->assertStringEndsWith('.png', $profile->avatar);
        $this->assertQueuedFor($profile->avatar, 'avatars', $profile->id);
    }

    public function test_the_app_profile_update_queues_the_job_once_the_row_names_the_original(): void
    {
        $user = $this->makeUser();
        $request = ProfileRequest::create('/api/profile/update', 'POST', [], [], ['image' => $this->png()]);
        $request->setUserResolver(fn () => User::find($user->id));

        app(ProfileService::class)->updateProfile($request);

        $profile = Profile::where('user_id', $user->id)->first();
        $this->assertQueuedFor($profile->avatar, 'avatars', $profile->id);
    }

    public function test_two_uploads_of_one_user_never_share_a_file_name_even_from_stale_models(): void
    {
        $user = $this->makeUser();
        $profile = Profile::firstOrCreate(['user_id' => $user->id]);

        // two requests that both loaded the user before either uploaded: each holds the same old count in memory
        $a = User::find($user->id);
        $b = User::find($user->id);

        $first = app(ProfileAvatarStore::class)->store(['image' => $this->png()], [], $a)->avatar;
        $second = app(ProfileAvatarStore::class)->store(['image' => $this->png()], [], $b)->avatar;

        $this->assertNotSame($first, $second, 'the second upload overwrote the file of the first');
        $this->assertSame($profile->id . '_' . ((int) $user->profile_count + 1), pathinfo($first, PATHINFO_FILENAME));
        $this->assertSame($profile->id . '_' . ((int) $user->profile_count + 2), pathinfo($second, PATHINFO_FILENAME));
        Storage::disk(Common::webDisk())->assertExists([$first, $second]);
    }
}
