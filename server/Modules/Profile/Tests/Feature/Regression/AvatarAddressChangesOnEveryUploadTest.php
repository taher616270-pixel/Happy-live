<?php

namespace Modules\Profile\Tests\Feature\Regression;

use App\Helpers\Common;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Profile\Entities\Profile;
use Modules\Profile\Http\Requests\ProfileRequest;
use Modules\Profile\Services\ProfileAvatarStore;
use Modules\Profile\Services\ProfilePicture;
use Modules\Profile\Services\ProfileService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * /storage is served immutable for 30 days: a new picture on an old address would show the old one for a month. The same user uploads the
 * same PNG twice by each way the app has, from requests that both loaded the user before either upload, and the address in the row (the url the
 * app is given) must be another one each time, with both files still there.
 */
class AvatarAddressChangesOnEveryUploadTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Common::webDisk());
        Queue::fake();
    }

    private function png(): UploadedFile
    {
        $copy = sys_get_temp_dir() . '/avaddr_' . uniqid() . '.bin';
        copy(__DIR__ . '/../../Fixtures/animated-picture/static.png', $copy);

        return new UploadedFile($copy, 'me.png', 'image/png', null, true);
    }

    private function assertTwoAddresses(string $first, string $second): void
    {
        $disk = Storage::disk(Common::webDisk());
        $this->assertNotSame($first, $second, 'the second picture took the address of the first');
        $this->assertNotSame($disk->url($first), $disk->url($second));
        $disk->assertExists([$first, $second]);
    }

    public function test_the_sign_up_upload_gives_another_address_each_time(): void
    {
        $user = $this->makeUser();
        $profile = Profile::firstOrCreate(['user_id' => $user->id]);
        [$a, $b] = [User::find($user->id), User::find($user->id)];

        $first = app(ProfileAvatarStore::class)->store(['image' => $this->png()], [], $a)->avatar;
        $second = app(ProfileAvatarStore::class)->store(['image' => $this->png()], [], $b)->avatar;

        $this->assertTwoAddresses($first, $second);
    }

    public function test_the_photo_posted_with_a_user_save_gives_another_address_each_time(): void
    {
        $user = $this->makeUser();
        Profile::firstOrCreate(['user_id' => $user->id]);
        [$a, $b] = [User::find($user->id), User::find($user->id)];

        app()->instance('request', Request::create('/x', 'POST', [], [], ['photo' => $this->png()]));
        ProfilePicture::storePostedPhoto($a);
        $first = Profile::where('user_id', $user->id)->value('avatar');

        app()->instance('request', Request::create('/x', 'POST', [], [], ['photo' => $this->png()]));
        ProfilePicture::storePostedPhoto($b);
        $second = Profile::where('user_id', $user->id)->value('avatar');

        $this->assertTwoAddresses($first, $second);
    }

    public function test_the_app_profile_update_gives_another_address_each_time(): void
    {
        $user = $this->makeUser();
        $addresses = [];
        foreach ([1, 2] as $_) {
            $request = ProfileRequest::create('/api/profile/update', 'POST', [], [], ['image' => $this->png()]);
            $request->setUserResolver(fn () => User::find($user->id));
            app(ProfileService::class)->updateProfile($request);
            $addresses[] = Profile::where('user_id', $user->id)->value('avatar');
        }

        $this->assertTwoAddresses($addresses[0], $addresses[1]);
    }
}
