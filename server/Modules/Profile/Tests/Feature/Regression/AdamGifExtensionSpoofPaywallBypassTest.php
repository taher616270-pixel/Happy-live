<?php

namespace Modules\Profile\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Helpers\Common;
use Modules\Profile\Http\Requests\ProfileRequest;
use App\Jobs\OptimizeMediaJob;
use Modules\Mall\Models\Pack;
use Modules\Profile\Entities\Profile;
use App\Rules\ImageSizeRule;
use Modules\Profile\Services\ProfileService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * ORIGINAL FINDING (proved by this file before the fix, kept on the record):
 * the animated-avatar paywall (pack type 22) was gated on the CLIENT FILENAME,
 * not on file content. Renaming an animated .gif to .png walked straight
 * through every layer and still landed on disk as a real .gif.
 *
 * STATUS: FIXED. Test E is inverted in place - the spoof is now refused.
 * Tests A and B still describe the surrounding reality and are unchanged: the
 * fixture really is an animated GIF, and Laravel's mimes: rule really does
 * accept it (it guesses from content, and gif is a legitimate avatar format for
 * a paying VIP) - which is exactly why the decision could not live there.
 * Tests C and D document DELIBERATE decisions; see their own docblocks.
 *
 * The full contract - spoof refused, honest GIF still sold to pack-22 owners,
 * and GIF still FREE in chat - is in
 * AvatarGifPaywallContentGuardTest.
 */
class AdamGifExtensionSpoofPaywallBypassTest extends RegressionTestCase
{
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
        $this->gifPath = sys_get_temp_dir() . '/adam_anim_' . uniqid() . '.gif';
        file_put_contents($this->gifPath, hex2bin($hex));
    }

    protected function tearDown(): void
    {
        @unlink($this->gifPath);
        parent::tearDown();
    }

    /** Same bytes, attacker-chosen filename + attacker-chosen Content-Type. */
    private function spoofed(string $name, string $mime): UploadedFile
    {
        $copy = sys_get_temp_dir() . '/adam_copy_' . uniqid() . '.bin';
        copy($this->gifPath, $copy);
        return new UploadedFile($copy, $name, $mime, null, true);
    }

    public function test_A_bytes_are_a_real_animated_gif(): void
    {
        $info = getimagesize($this->gifPath);
        $this->assertSame('image/gif', $info['mime']);
        $this->assertSame(
            2,
            substr_count(file_get_contents($this->gifPath), hex2bin('21f904')),
            'fixture must be multi-frame (animated), otherwise the payoff is not a paid feature'
        );
    }

    public function test_B_controller_validator_accepts_the_spoofed_file(): void
    {
        // Exact rules from ProfileController::update():37
        $v = Validator::make(
            ['image' => $this->spoofed('avatar.png', 'image/png')],
            ['image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', new ImageSizeRule()]]
        );
        $this->assertFalse($v->fails(), 'controller validator blocked it: ' . $v->errors());
    }

    /**
     * DELIBERATE, and it is not where the bypass lived.
     *
     * validateMedia still does not compare the extension with the mime, because
     * image_picker on Android re-encodes what it hands us (ImageResizer picks
     * PNG or JPEG from bitmap.hasAlpha()) while keeping the ORIGINAL filename.
     * Pictures are picked with imageQuality: 85, i.e. always through that
     * re-encode, so an equality rule would 422 a large share of legitimate
     * Android uploads across three live clients.
     *
     * What changed is that the extension now carries no authority anywhere:
     * validateMedia reads the allow-list off the content and hands the caller
     * back the VERIFIED mime, which is what the paywall decides on.
     */
    public function test_C_validateMedia_has_no_extension_mime_crosscheck(): void
    {
        $r = Common::validateMedia($this->spoofed('avatar.png', 'image/png'), 'profile');
        $this->assertTrue($r['valid'], 'validateMedia rejected: ' . ($r['error'] ?? ''));

        // ...and it now tells the caller what the file REALLY is.
        $this->assertSame('image/gif', $r['mime']);
        $this->assertSame('gif', $r['extension']);
    }

    /**
     * WAS: "the dead rule that would have caught it" - App\Rules\OptimizedImageRule
     * cross-checked extension against mime and was wired to nothing.
     *
     * It is now DELETED, and this asserts it stays deleted. Dead code that
     * describes a WRONG fix is more dangerous than ordinary dead code: the next
     * developer finds it, reads "extension does not match its content", assumes
     * the answer was written and merely never connected - and connects it. That
     * rule would 422 a large share of legitimate Android uploads, because
     * image_picker re-encodes on imageQuality (PNG vs JPEG from
     * bitmap.hasAlpha()) while keeping the original filename. See test C.
     *
     * App\Traits\SecureFileUploadTrait goes with it: zero references, and a
     * strictly weaker duplicate of Common::upload (its "crosscheck" only logged
     * a warning and then carried on).
     */
    public function test_D_the_dead_rule_that_described_a_wrong_fix_is_gone(): void
    {
        $this->assertFileDoesNotExist(
            base_path('app/Rules/OptimizedImageRule.php'),
            'OptimizedImageRule is back; it encodes an extension-vs-mime rule that breaks Android uploads'
        );
        $this->assertFileDoesNotExist(
            base_path('app/Traits/SecureFileUploadTrait.php'),
            'SecureFileUploadTrait is back; Common::upload is the single upload path'
        );

        // autoload: false - a stale composer classmap (before `composer
        // dump-autoload`, which deploy runs) would otherwise try to include the
        // deleted file and raise instead of answering.
        $this->assertFalse(class_exists('App' . chr(92) . 'Rules' . chr(92) . 'OptimizedImageRule', false));
        $this->assertFalse(trait_exists('App' . chr(92) . 'Traits' . chr(92) . 'SecureFileUploadTrait', false));
    }

    public function test_E_end_to_end_free_user_gets_animated_gif_avatar(): void
    {
        Queue::fake();

        $user = $this->makeUser();
        Profile::firstOrCreate(['user_id' => $user->id]);
        $this->assertFalse(
            \App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 22, false),
            'fixture user must NOT own the animated-avatar pack'
        );

        $service = app(ProfileService::class);

        // ---- CONTROL: honest filename -> paywall fires ----
        $honest = ProfileRequest::create('/api/v1/profile/update', 'POST', [], [], [
            'image' => $this->spoofed('avatar.gif', 'image/gif'),
        ]);
        $honest->setUserResolver(fn () => $user->fresh());

        $blocked = false;
        try {
            $service->updateProfile($honest);
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'CONTROL FAILED: paywall did not fire on an honest .gif');

        // ---- ATTACK: identical bytes renamed .png ----
        // WAS: sailed through and stored a real animated .gif for free.
        // NOW: the gate reads the verified mime, so it fires on these bytes
        // exactly as it does on the honest .gif above.
        $before = Profile::where('user_id', $user->id)->value('avatar');

        $attack = ProfileRequest::create('/api/v1/profile/update', 'POST', [], [], [
            'image' => $this->spoofed('avatar.png', 'image/png'),
        ]);
        $attack->setUserResolver(fn () => $user->fresh());

        $bypassed = true;
        try {
            $service->updateProfile($attack);
        } catch (\Throwable $e) {
            $bypassed = false;
        }
        $this->assertFalse($bypassed, 'BYPASS OPEN: the renamed GIF bought a free animated avatar');

        $this->assertSame(
            $before,
            Profile::where('user_id', $user->id)->value('avatar'),
            'the spoofed upload still replaced the avatar'
        );

        // No GIF bytes were written for a user who never paid, and the GIF
        // branch of the optimizer was never reached.
        $this->assertSame([], array_filter(
            Storage::disk(Common::webDisk())->allFiles('profile'),
            fn ($f) => str_ends_with($f, '.gif')
        ));
        Queue::assertNotPushed(OptimizeMediaJob::class, function ($job) {
            return str_ends_with($job->storagePath, '.gif');
        });
    }
}
