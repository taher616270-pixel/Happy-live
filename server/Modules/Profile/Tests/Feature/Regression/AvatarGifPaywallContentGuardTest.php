<?php

namespace Modules\Profile\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Helpers\Common;
use Modules\Profile\Http\Requests\ProfileRequest;
use Modules\Profile\Entities\Profile;
use Modules\Profile\Services\ProfileService;
use Illuminate\Http\UploadedFile;
use Modules\Profile\Services\ProfileAvatarStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * GUARD (was AdamGifExtensionSpoofPaywallBypassTest, which proved the bypass).
 *
 * The product rule, stated by the owner:
 *
 *   profile avatar  ->  GIF is a PAID VIP feature (packs.type = 22)
 *   chat 1:1        ->  GIF is FREE for everyone, like WhatsApp
 *
 * The bug was never "GIF is dangerous" - it was that the avatar paywall asked
 * the CLIENT FILENAME what the file is. An animated GIF renamed avatar.png
 * walked through the gate and was still stored as a real .gif, so any free user
 * got the paid animated avatar.
 *
 * So this guard has to hold both halves at once, and the second half matters as
 * much as the first: a fix that closed the bypass by tightening GIF globally
 * would break GIF in chat for three live clients.
 */
class AvatarGifPaywallContentGuardTest extends RegressionTestCase
{
    use \Modules\Profile\Tests\Support\RequiresFeatures;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    private string $gifPath;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');

        // A genuine 2-frame animated GIF89a (NETSCAPE2.0 loop block).
        $hex = '474946383961'
            . '0100010080000000' . '000000ffffff'
            . '21ff0b4e45545343415045322e30030100000000'
            . '21f904040a0000002c0000000001000100000202440100'
            . '21f904040a0000002c0000000001000100000202440100'
            . '3b';
        $this->gifPath = sys_get_temp_dir() . '/gifguard_' . uniqid() . '.gif';
        file_put_contents($this->gifPath, hex2bin($hex));
    }

    protected function tearDown(): void
    {
        @unlink($this->gifPath);
        parent::tearDown();
    }

    /** The same GIF bytes under an attacker-chosen name and Content-Type. */
    private function gifNamed(string $name, string $mime): UploadedFile
    {
        $copy = sys_get_temp_dir() . '/gifguard_copy_' . uniqid() . '.bin';
        copy($this->gifPath, $copy);

        return new UploadedFile($copy, $name, $mime, null, true);
    }

    private function grantAnimatedAvatarPack(int $userId): void
    {
        // #1309 phase 3: the animated-avatar paywall (privilege 22) opens for a running VIP whose level carries it; the pack alone no longer does
        $this->grantBehaviourByVip($userId, [22]);
        DB::table('packs')->insert([
            'user_id'    => $userId,
            'type'       => 22,
            'get_type'   => 4,
            'target_id'  => null,
            'num'        => 1,
            'use_num'    => 1,
            'expire'     => 0,
            'is_used'    => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function updateAvatar(int $userId, UploadedFile $file): void
    {
        $request = ProfileRequest::create('/api/v1/profile/update', 'POST', [], [], ['image' => $file]);
        $request->setUserResolver(fn () => \App\Models\User::find($userId));

        app(ProfileService::class)->updateProfile($request);
    }

    // -- half 1: the avatar paywall is decided on content --------------------

    public function test_validate_media_reports_the_verified_mime_not_the_name(): void
    {
        $result = Common::validateMedia($this->gifNamed('avatar.png', 'image/png'), 'profile');

        $this->assertTrue($result['valid']);
        $this->assertSame('image/gif', $result['mime'], 'callers must be handed the mime read from the bytes');
        $this->assertSame('gif', $result['extension']);
    }

    public function test_a_free_user_cannot_get_an_animated_avatar_by_renaming_the_gif(): void
    {
        Queue::fake();

        $user = $this->makeUser();
        Profile::firstOrCreate(['user_id' => $user->id]);
        $this->assertFalse(\App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 22, false), 'fixture user must not own pack 22');

        // A profile is born with a generated letter avatar; the spoof must not
        // replace it.
        $before = Profile::where('user_id', $user->id)->value('avatar');

        $blocked = false;
        try {
            $this->updateAvatar($user->id, $this->gifNamed('avatar.png', 'image/png'));
        } catch (\Throwable $e) {
            $blocked = true;
        }

        $this->assertTrue($blocked, 'BYPASS OPEN: a .png-named animated GIF still bought a free animated avatar');
        $this->assertSame(
            $before,
            Profile::where('user_id', $user->id)->value('avatar'),
            'the spoofed upload still replaced the avatar'
        );
        $this->assertSame(
            [],
            array_filter(
                Storage::disk(Common::webDisk())->allFiles('profile'),
                fn ($f) => str_ends_with($f, '.gif')
            ),
            'GIF bytes reached the avatar folder for a user who never paid'
        );
    }

    public function test_the_honest_gif_is_still_blocked_for_a_free_user(): void
    {
        Queue::fake();

        $user = $this->makeUser();
        Profile::firstOrCreate(['user_id' => $user->id]);

        $blocked = false;
        try {
            $this->updateAvatar($user->id, $this->gifNamed('avatar.gif', 'image/gif'));
        } catch (\Throwable $e) {
            $blocked = true;
        }

        $this->assertTrue($blocked, 'CONTROL: the paywall must fire on an honest .gif too');
    }

    /**
     * The paywall must still SELL. A VIP who owns pack 22 keeps the animated
     * avatar, stored as a real .gif with the animation intact.
     */
    public function test_a_vip_who_owns_pack_22_still_gets_the_animated_avatar(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        Queue::fake();

        $user = $this->makeUser();
        Profile::firstOrCreate(['user_id' => $user->id]);
        $this->grantAnimatedAvatarPack($user->id);
        $this->assertTrue(\App\Support\FeatureCalls::call('vip.privilege_has', false, $user, 22), 'the level carries the animated-picture privilege');

        $this->updateAvatar($user->id, $this->gifNamed('avatar.gif', 'image/gif'));

        $avatar = Profile::where('user_id', $user->id)->value('avatar');
        $this->assertNotNull($avatar, 'a paying VIP was refused the feature they bought');
        $this->assertStringEndsWith('.gif', $avatar);

        $stored = Storage::disk(Common::webDisk())->get($avatar);
        $this->assertStringStartsWith('GIF89a', $stored);
        $this->assertSame(2, substr_count($stored, hex2bin('21f904')), 'the animation must survive the upload');
    }

    // -- half 2: GIF stays free everywhere it is supposed to be --------------

    /**
     * Chat is WhatsApp-like: GIF for everyone, no VIP gate. The chat path does
     * not go through validateMedia at all - Modules\Chat MessageService calls
     * Common::upload with the default image allow-list - so this asserts the
     * uploader itself still accepts an animated GIF and stores it as a .gif.
     */
    public function test_an_animated_gif_is_accepted_in_chat_with_no_privilege_at_all(): void
    {
        $user = $this->makeUser();
        $this->assertFalse(\App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 22, false), 'the chat sender must own nothing');

        $path = Common::upload('Chat_testing/chat_1', $this->gifNamed('funny.gif', 'image/gif'));

        $this->assertStringEndsWith('.gif', $path);
        $stored = Storage::disk(Common::webDisk())->get($path);
        $this->assertStringStartsWith('GIF89a', $stored);
        $this->assertSame(2, substr_count($stored, hex2bin('21f904')), 'chat must keep the animation');
    }

    /**
     * Structural: the chat GIF branch must never grow a pack check. If someone
     * "hardens" GIF by copying the avatar gate into chat, this fails.
     */
    public function test_the_chat_gif_branch_carries_no_paywall(): void
    {
        $source = file_get_contents(base_path('Modules/Chat/Http/Services/MessageService.php'));
        $start = strpos($source, 'function processGifFile');
        $this->assertNotFalse($start, 'processGifFile is gone - re-point this guard');

        $branch = substr($source, $start, 700);
        $this->assertStringNotContainsString('hasInPack', $branch, 'a VIP gate appeared on chat GIF; GIF in chat is free');
        $this->assertStringNotContainsString('gifImage', $branch);
    }

    /**
     * WHY THIS IS NOT AN EXTENSION-VS-MIME EQUALITY CHECK.
     *
     * image_picker on Android re-encodes what it hands us: ImageResizer picks
     * PNG or JPEG from bitmap.hasAlpha() and keeps the ORIGINAL filename, so an
     * opaque photo.png comes back as JPEG bytes still called .png. Pictures
     * are picked with imageQuality: 85, i.e. always through that re-encode.
     * An equality rule would 422 a large share of legitimate Android uploads.
     */
    public function test_a_legitimate_android_reencode_is_not_rejected(): void
    {
        $jpeg = imagecreatetruecolor(8, 8);
        $tmp = sys_get_temp_dir() . '/gifguard_reencode_' . uniqid() . '.bin';
        imagejpeg($jpeg, $tmp);
        imagedestroy($jpeg);

        // JPEG bytes still carrying the picked file's .png name.
        $file = new UploadedFile($tmp, 'scaled_photo.png', 'image/png', null, true);
        $result = Common::validateMedia($file, 'profile');

        @unlink($tmp);

        $this->assertTrue(
            $result['valid'],
            'the Android image_picker re-encode was rejected - this breaks picture uploads: ' . ($result['error'] ?? '')
        );
        $this->assertSame('image/jpeg', $result['mime']);
    }

    // -- half 3: the same paywall on the URL avatar path ---------------------

    /**
     * The Google/URL registration avatar (ProfileAvatarStore::storeFromUrl) had
     * NO pack check at all - a third way into the same paid feature. `image`
     * may be an arbitrary https string, so any host that serves a GIF handed a
     * brand-new free account the animated avatar.
     *
     * The URL is fetched for real by UrlValidator (whitelist + DNS + private-IP
     * check) before Http is ever called, so these skip rather than fail when
     * the sandbox has no DNS.
     */
    private function urlAvatarHost(): string
    {
        $host = 'storage.googleapis.com';
        if (gethostbyname($host) === $host) {
            $this->markTestSkipped('no DNS in this environment; UrlValidator resolves the host for real');
        }

        return $host;
    }

    private function fakeUrlAvatar(string $contentType): string
    {
        $host = $this->urlAvatarHost();
        $url = 'https://' . $host . '/qa/avatar-' . uniqid() . '.png';

        Http::fake([
            $host . '/*' => Http::response(
                file_get_contents($this->gifPath),
                200,
                ['Content-Type' => $contentType]
            ),
        ]);

        return $url;
    }

    public function test_a_url_avatar_cannot_buy_an_animated_gif_for_free(): void
    {
        $user = $this->makeUser();
        $url = $this->fakeUrlAvatar('image/gif');

        $profile = app(ProfileAvatarStore::class)->store(['image' => $url], [], $user);

        $this->assertNull($profile, 'the URL avatar path handed out the paid feature');
        $this->assertSame([], array_filter(
            Storage::disk(Common::webDisk())->allFiles('profile'),
            fn ($f) => str_ends_with($f, '.gif')
        ));
    }

    /**
     * THE FAILURE SEMANTIC, and it is the whole point: refuse the IMAGE, never
     * the registration. Every other failure in storeFromUrl warns and
     * returns null, the caller discards the result, and the account is created
     * with the default avatar. A user signing up without a picture is a far
     * smaller harm than a user who cannot create an account at all.
     */
    public function test_refusing_the_url_avatar_never_breaks_registration(): void
    {
        $user = $this->makeUser();
        $url = $this->fakeUrlAvatar('image/gif');

        $threw = false;
        try {
            app(ProfileAvatarStore::class)->store(['image' => $url], [], $user);
        } catch (\Throwable $e) {
            $threw = true;
        }

        $this->assertFalse($threw, 'a refused avatar aborted the registration; it must only skip the image');
    }

    /**
     * The Content-Type is asserted by whichever server the URL points at, i.e.
     * by the attacker. Declaring image/png over GIF bytes must not move the gate.
     */
    public function test_the_declared_content_type_cannot_talk_past_the_bytes(): void
    {
        $user = $this->makeUser();
        $url = $this->fakeUrlAvatar('image/png');

        $this->assertNull(
            app(ProfileAvatarStore::class)->store(['image' => $url], [], $user),
            'a spoofed Content-Type walked the GIF past the paywall'
        );
    }

    public function test_a_vip_still_gets_an_animated_avatar_from_a_url(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        $user = $this->makeUser();
        $this->grantAnimatedAvatarPack($user->id);
        $url = $this->fakeUrlAvatar('image/gif');

        $profile = app(ProfileAvatarStore::class)->store(['image' => $url], [], $user);

        $this->assertNotNull($profile, 'a paying VIP was refused the feature they bought');
        $this->assertStringEndsWith('.gif', (string) $profile->avatar);
    }
}
