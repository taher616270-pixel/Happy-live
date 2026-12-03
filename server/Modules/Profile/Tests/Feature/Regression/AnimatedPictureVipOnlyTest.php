<?php

namespace Modules\Profile\Tests\Feature\Regression;

use App\Helpers\Common;
use App\Jobs\ConvertImageToWebPJob;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Entities\Profile;
use Modules\Profile\Http\Requests\ProfileRequest;
use Modules\Profile\Services\ProfileAvatarStore;
use Modules\Profile\Services\ProfilePicture;
use Modules\Profile\Services\ProfileService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 2026-11-16: no picture that moves unless the person holds the VIP privilege 22. The old rule only looked for image/gif, so an
 * animated WebP and an APNG walked in as a free user's avatar and cover. The files here are real (fixtures/animated-picture), the
 * rule reads their bytes, and the name or mime the client sends changes nothing.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Mall')]
#[\PHPUnit\Framework\Attributes\Group('needs:Vip')]
class AnimatedPictureVipOnlyTest extends RegressionTestCase
{
    use \Modules\Profile\Tests\Support\RequiresFeatures;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    private const MOVING = ['animated.webp', 'animated.apng', 'two-frames.gif', 'one-frame.gif'];
    private const STILL = ['static.png', 'static.jpg', 'static.webp'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Common::webDisk());
        Queue::fake();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    /** A copy of the fixture under a name and mime that lie (every moving file is called a .png). */
    private function file(string $fixture, bool $lie = true): UploadedFile
    {
        $copy = sys_get_temp_dir() . '/animpic_' . uniqid() . '.bin';
        copy(__DIR__ . '/../../Fixtures/animated-picture/' . $fixture, $copy);

        return new UploadedFile($copy, $lie ? 'photo.png' : $fixture, $lie ? 'image/png' : null, null, true);
    }

    private function vip(int $userId): void
    {
        $this->grantBehaviourByVip($userId, [22]);
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => 22, 'get_type' => 4, 'target_id' => null, 'num' => 1, 'use_num' => 1,
            'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function updateProfile(int $userId, array $files): void
    {
        $request = ProfileRequest::create('/api/profile/update', 'POST', [], [], $files);
        $request->setUserResolver(fn () => \App\Models\User::find($userId));
        app(ProfileService::class)->updateProfile($request);
    }

    private function refused(callable $do): bool
    {
        try {
            $do();
        } catch (\Throwable $e) {
            return true;
        }

        return false;
    }

    public static function moving(): array
    {
        return array_combine(self::MOVING, array_map(fn ($f) => [$f], self::MOVING));
    }

    public static function still(): array
    {
        return array_combine(self::STILL, array_map(fn ($f) => [$f], self::STILL));
    }

    /** @dataProvider moving */
    public function test_a_free_user_cannot_set_a_moving_avatar(string $fixture): void
    {
        $user = $this->makeUser();
        Profile::firstOrCreate(['user_id' => $user->id]);
        $before = Profile::where('user_id', $user->id)->value('avatar');

        $this->assertTrue($this->refused(fn () => $this->updateProfile($user->id, ['image' => $this->file($fixture)])), "$fixture got in as a free avatar");
        $this->assertSame($before, Profile::where('user_id', $user->id)->value('avatar'));
    }

    /** @dataProvider moving */
    public function test_a_vip_with_privilege_22_keeps_the_moving_avatar(string $fixture): void
    {
        $this->requireFeatures('Vip', 'Mall');
        $user = $this->makeUser();
        Profile::firstOrCreate(['user_id' => $user->id]);
        $this->vip($user->id);
        $before = Profile::where('user_id', $user->id)->value('avatar');

        $this->updateProfile($user->id, ['image' => $this->file($fixture)]);

        $this->assertNotSame($before, Profile::where('user_id', $user->id)->value('avatar'), "$fixture was refused for a holder of 22");
    }

    /** @dataProvider still */
    public function test_a_still_picture_is_an_avatar_for_everyone(string $fixture): void
    {
        $user = $this->makeUser();
        Profile::firstOrCreate(['user_id' => $user->id]);
        $before = Profile::where('user_id', $user->id)->value('avatar');

        $this->updateProfile($user->id, ['image' => $this->file($fixture, false)]);

        $this->assertNotSame($before, Profile::where('user_id', $user->id)->value('avatar'), "$fixture (still) was refused");
    }

    /** @dataProvider moving */
    public function test_the_sign_up_upload_follows_the_same_rule(string $fixture): void
    {
        $free = $this->makeUser();
        $this->assertTrue($this->refused(fn () => app(ProfileAvatarStore::class)->store(['image' => $this->file($fixture)], [], $free)));

        $still = $this->makeUser();
        $this->assertNotNull(app(ProfileAvatarStore::class)->store(['image' => $this->file('static.png', false)], [], $still));
    }

    private function fakeUrl(string $fixture): string
    {
        $host = 'storage.googleapis.com';
        if (gethostbyname($host) === $host) {
            $this->markTestSkipped('no DNS in this environment; UrlValidator resolves the host for real');
        }
        Http::fake([$host . '/*' => Http::response(file_get_contents(__DIR__ . '/../../Fixtures/animated-picture/' . $fixture), 200, ['Content-Type' => 'image/png'])]);

        return 'https://' . $host . '/qa/avatar-' . uniqid() . '.png';
    }

    /** @dataProvider moving */
    public function test_a_url_avatar_that_moves_is_refused_for_a_free_user(string $fixture): void
    {
        $user = $this->makeUser();
        $this->assertNull(app(ProfileAvatarStore::class)->store(['image' => $this->fakeUrl($fixture)], [], $user), "$fixture came in through the url");
    }

    /** @dataProvider still */
    public function test_a_url_avatar_that_is_still_is_kept(string $fixture): void
    {
        $user = $this->makeUser();
        $this->assertNotNull(app(ProfileAvatarStore::class)->store(['image' => $this->fakeUrl($fixture)], [], $user));
    }

    /** @dataProvider moving */
    public function test_a_posted_photo_of_a_user_save_follows_the_same_rule(string $fixture): void
    {
        $user = $this->makeUser();
        $profile = Profile::firstOrCreate(['user_id' => $user->id]);
        $before = $profile->avatar;
        app()->instance('request', Request::create('/x', 'POST', [], [], ['photo' => $this->file($fixture)]));

        ProfilePicture::storePostedPhoto($user);

        $this->assertSame($before, Profile::where('user_id', $user->id)->value('avatar'), "$fixture came in as a posted photo");
    }

    public function test_a_panel_staff_member_may_post_a_moving_photo(): void
    {
        $user = $this->makeUser();
        $profile = Profile::firstOrCreate(['user_id' => $user->id]);
        $before = $profile->avatar;
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => 'anim-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'anim', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(\App\Models\Admin::find($adminId), 'admin');
        app()->instance('request', Request::create('/x', 'POST', [], [], ['photo' => $this->file('animated.webp')]));

        ProfilePicture::storePostedPhoto($user);

        $this->assertNotSame($before, Profile::where('user_id', $user->id)->value('avatar'), 'the panel is exempt: the moving photo was taken');
    }

    /** @dataProvider moving */
    public function test_a_free_user_cannot_add_a_moving_cover(string $fixture): void
    {
        $user = $this->makeUser();
        $this->assertTrue($this->refused(fn () => $this->updateProfile($user->id, ['new_multi_image' => [$this->file($fixture)]])));
        $this->assertSame(0, $user->images()->count());
    }

    public function test_one_moving_file_among_still_ones_stores_none(): void
    {
        $user = $this->makeUser();
        $this->assertTrue($this->refused(fn () => $this->updateProfile($user->id, ['new_multi_image' => [$this->file('static.png', false), $this->file('animated.webp')]])));
        $this->assertSame(0, $user->images()->count());
    }

    /** @dataProvider still */
    public function test_a_still_cover_is_added_for_everyone(string $fixture): void
    {
        $user = $this->makeUser();
        $this->updateProfile($user->id, ['new_multi_image' => [$this->file($fixture, false)]]);
        $this->assertSame(1, $user->images()->count());
    }

    public function test_a_vip_adds_a_moving_cover(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        $user = $this->makeUser();
        $this->vip($user->id);
        $this->updateProfile($user->id, ['new_multi_image' => [$this->file('animated.apng')]]);
        $this->assertSame(1, $user->images()->count());
    }

    /** @dataProvider moving */
    public function test_replacing_a_cover_with_a_moving_one_is_refused_for_a_free_user(string $fixture): void
    {
        $user = $this->makeUser();
        Sanctum::actingAs($user);
        $path = Common::upload('profile', $this->file('static.png', false));
        $row = $user->images()->create(['img' => $path]);

        $this->post("api/update-user-image/{$row->id}", ['new_multi_image' => $this->file($fixture)])->assertStatus(422);

        $this->assertSame($path, $row->fresh()->img);
        Queue::assertNotPushed(ConvertImageToWebPJob::class);
    }

    /** @dataProvider still */
    public function test_replacing_a_cover_with_a_still_one_works_for_everyone(string $fixture): void
    {
        $user = $this->makeUser();
        Sanctum::actingAs($user);
        $row = $user->images()->create(['img' => Common::upload('profile', $this->file('static.png', false))]);

        $this->post("api/update-user-image/{$row->id}", ['new_multi_image' => $this->file($fixture, false)])->assertStatus(200);
    }

    public function test_a_vip_replaces_a_cover_with_a_moving_one(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        $user = $this->makeUser();
        $this->vip($user->id);
        Sanctum::actingAs($user);
        $row = $user->images()->create(['img' => Common::upload('profile', $this->file('static.png', false))]);

        $this->post("api/update-user-image/{$row->id}", ['new_multi_image' => $this->file('animated.webp')])->assertStatus(200);
    }

    /** The cover field the panel's user forms carry (Profile registers it); saving runs its `saved` hook as the form does. */
    private function saveCoversThroughTheForm(\App\Models\User $user, string $screen, array $files): void
    {
        $slot = \App\Admin\Support\PanelSlots::get('users.form_field', 'cover_photos');
        $form = new \Encore\Admin\Form($user);
        ($slot['apply'])($form, $screen);
        app()->instance('request', Request::create('/x', 'POST', [], [], ['cover_files' => $files]));
        $call = new \ReflectionMethod($form, 'callSaved');
        $call->setAccessible(true);
        $call->invoke($form);
    }

    public function test_the_portal_users_form_drops_a_moving_cover_for_a_user_without_22(): void
    {
        Queue::fake();
        $user = $this->makeUser();

        $this->saveCoversThroughTheForm($user, 'portal-users', [$this->file('animated.webp'), $this->file('static.png', false)]);

        $this->assertSame(1, $user->images()->count(), 'the still cover is kept, the moving one is dropped');
    }

    public function test_the_portal_users_form_keeps_a_moving_cover_for_a_vip_with_22(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        Queue::fake();
        $user = $this->makeUser();
        $this->vip($user->id);

        $this->saveCoversThroughTheForm($user, 'portal-users', [$this->file('animated.webp')]);

        $this->assertSame(1, $user->images()->count());
    }

    public function test_the_staff_users_form_still_takes_a_moving_cover(): void
    {
        Queue::fake();
        $user = $this->makeUser();

        $this->saveCoversThroughTheForm($user, 'users', [$this->file('animated.webp')]);

        $this->assertSame(1, $user->images()->count(), 'the staff screen is exempt');
    }

    /** The app shows a refusal and never an error page: a refused moving picture is a 422 with the translated message, not a 500. */
    private function assertRefusedAs422($response): void
    {
        $response->assertStatus(422);
        $this->assertSame(__('profile::api_responses.gifImage'), $response->json('message'));
        $this->assertStringContainsString('animated', (string) $response->json('message'));
    }

    public function test_a_refused_moving_avatar_answers_422_with_the_message(): void
    {
        $user = $this->makeUser();
        Sanctum::actingAs($user);

        $this->assertRefusedAs422($this->post('api/profile/update', ['image' => $this->file('animated.webp')]));
    }

    public function test_a_refused_moving_cover_added_with_the_profile_answers_422_with_the_message(): void
    {
        $user = $this->makeUser();
        Sanctum::actingAs($user);

        $this->assertRefusedAs422($this->post('api/profile/update', ['new_multi_image' => [$this->file('animated.apng')]]));
    }

    public function test_a_refused_moving_cover_replaced_answers_422_with_the_message(): void
    {
        $user = $this->makeUser();
        Sanctum::actingAs($user);
        $row = $user->images()->create(['img' => Common::upload('profile', $this->file('static.png', false))]);

        $this->assertRefusedAs422($this->post("api/update-user-image/{$row->id}", ['new_multi_image' => $this->file('two-frames.gif')]));
    }

    public function test_a_refused_moving_sign_up_avatar_is_a_validation_refusal_not_a_server_error(): void
    {
        $free = $this->makeUser();
        try {
            app(ProfileAvatarStore::class)->store(['image' => $this->file('one-frame.gif')], [], $free);
            $this->fail('the moving sign-up avatar was taken');
        } catch (\App\Exceptions\CValidationException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame(__('profile::api_responses.gifImage'), $e->getMessage());
        }
    }

    /** an upload PHP itself flagged as broken: the media check refuses it with its own translated text */
    private function brokenUpload(): UploadedFile
    {
        $copy = sys_get_temp_dir() . '/animpic_' . uniqid() . '.bin';
        copy(__DIR__ . '/../../Fixtures/animated-picture/static.png', $copy);

        return new UploadedFile($copy, 'photo.png', 'image/png', UPLOAD_ERR_PARTIAL, true);
    }

    public function test_a_media_refusal_of_the_profile_picture_is_a_422_refusal(): void
    {
        $user = $this->makeUser();
        $request = ProfileRequest::create('/api/profile/update', 'POST', [], [], ['image' => $this->brokenUpload()]);
        $request->setUserResolver(fn () => $user);

        try {
            app(ProfileService::class)->updateProfile($request);
            $this->fail('the broken upload was taken');
        } catch (\App\Exceptions\CValidationException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertNotSame('', $e->getMessage());
        }
    }

    public function test_a_media_refusal_of_the_sign_up_avatar_is_a_422_refusal(): void
    {
        $user = $this->makeUser();

        try {
            app(ProfileAvatarStore::class)->store(['image' => $this->brokenUpload()], [], $user);
            $this->fail('the broken upload was taken');
        } catch (\App\Exceptions\CValidationException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    /** the request's own checks answer a bad date first (422 with the field); the writer is the last line before the column and refuses the same way */
    public function test_the_last_line_before_the_birthday_column_refuses_with_a_422_message(): void
    {
        $user = $this->makeUser();

        try {
            app(\Modules\Profile\PersonalData\Services\PersonalDataWriter::class)->save($user, ['birthday' => now()->subYears(5)->format('Y-m-d')]);
            $this->fail('an under-18 date of birth was stored');
        } catch (\App\Exceptions\CValidationException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame(__('Please select your date of birth'), $e->getMessage());
        }
    }

    public function test_an_unexpected_fault_answers_500_with_a_generic_text_and_the_real_one_only_in_the_log(): void
    {
        $user = $this->makeUser();
        Sanctum::actingAs($user);
        \App\Support\ProfileUpdateParts::register(
            'boom_1116',
            fn () => ['boom_1116' => ['nullable']],
            function (): void {
                throw new \Exception('SECRET-internal-detail-1116');
            }
        );
        $logged = [];
        \Illuminate\Support\Facades\Log::listen(function ($e) use (&$logged) { $logged[] = $e->message . ' ' . json_encode($e->context); });

        try {
            $response = $this->postJson('api/profile/update', ['boom_1116' => 'x']);
        } finally {
            $parts = new \ReflectionProperty(\App\Support\ProfileUpdateParts::class, 'parts');
            $parts->setAccessible(true);
            $all = $parts->getValue();
            unset($all['boom_1116']);
            $parts->setValue(null, $all);
        }

        $response->assertStatus(500);
        $this->assertSame(__('api_responses.something_went_wrong'), $response->json('message'));
        $this->assertStringNotContainsString('SECRET-internal-detail-1116', $response->getContent());
        $this->assertStringContainsString('SECRET-internal-detail-1116', implode("\n", $logged), 'the real text is in the log');
    }
}
