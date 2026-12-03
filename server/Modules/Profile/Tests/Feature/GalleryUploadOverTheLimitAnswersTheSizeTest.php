<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Helpers\Common;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Profile\Entities\ProfileGallary;
use Modules\Profile\Http\Controllers\GalleryImageController;
use Tests\TestCase;

/**
 * A cover replaced with a file the upload refuses for its size: the refusal is a ValidationException that carries the size, so the person is told it
 * (the controller reads the words of a refusal with SafeRefusal), the old cover stays and nothing is stored. A fault that is not a refusal is still the
 * generic text.
 *
 * The request's own rule (max:10240) is the same ceiling as the upload's, so over HTTP a file that big is stopped one step before the upload. The
 * controller is called with a file that passes the rule (it reports 2KB the first time it is asked) and is over the limit for the upload (10MB + 1
 * the next time), which is the only way the upload's own refusal reaches this catch.
 */
final class GalleryUploadOverTheLimitAnswersTheSizeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Common::webDisk());
        Queue::fake();
    }

    private function bigForTheUpload(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'gal');
        imagepng(imagecreatetruecolor(2, 2), $path);

        return new class($path, 'a.png', 'image/png', null, true) extends UploadedFile {
            private int $asked = 0;

            public function getSize(): int|false
            {
                return ++$this->asked === 1 ? 2048 : 10 * 1024 * 1024 + 1;
            }
        };
    }

    private function failingForTheUpload(?\Throwable $secondAsk, string $mime = 'image/png'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'gal');
        imagepng(imagecreatetruecolor(2, 2), $path);

        return new class($path, 'a.png', 'image/png', null, true, $secondAsk, $mime) extends UploadedFile {
            private int $asked = 0;

            public function __construct(string $path, string $name, string $m, ?int $e, bool $t, private ?\Throwable $secondAsk, private string $mime)
            {
                parent::__construct($path, $name, $m, $e, $t);
            }

            public function getSize(): int|false
            {
                if (++$this->asked > 1 && $this->secondAsk) {
                    throw $this->secondAsk;
                }

                return 2048;
            }

            public function getMimeType(): ?string
            {
                return $this->asked > 1 ? $this->mime : 'image/png'; // the rule reads a png; the upload (which asks the size again) reads this
            }
        };
    }

    private function replace(User $user, int $rowId, UploadedFile $file): \Illuminate\Http\JsonResponse
    {
        $request = Request::create("/api/update-user-image/{$rowId}", 'POST', [], [], ['new_multi_image' => $file]);
        app()->instance('request', $request);
        $request->setUserResolver(fn () => $user); // after instance(): binding a request resets its resolver to the guard's

        return app(GalleryImageController::class)->update_user_multi_images($rowId, $request);
    }

    public function test_a_cover_the_upload_refuses_for_its_size_is_answered_with_the_size_and_nothing_is_stored(): void
    {
        $user = User::factory()->create();
        $old = Common::upload('profile', UploadedFile::fake()->image('old.png', 10, 10));
        $row = $user->images()->create(['img' => $old]);
        $filesBefore = Storage::disk(Common::webDisk())->allFiles();

        $response = $this->replace($user, $row->id, $this->bigForTheUpload());

        $this->assertSame(400, $response->getStatusCode());
        $message = (string) $response->getData(true)['message'];
        $this->assertStringContainsString('10MB', $message, 'the person is told the limit');
        $this->assertNotSame(__('api_responses.something_went_wrong'), $message);
        $this->assertSame($old, ProfileGallary::whereKey($row->id)->value('img'), 'the old cover stays');
        $this->assertSame($filesBefore, Storage::disk(Common::webDisk())->allFiles(), 'nothing was stored');
    }

    public function test_a_fault_that_is_not_a_refusal_is_answered_with_the_generic_text_and_its_words_never_leave(): void
    {
        $user = User::factory()->create();
        $old = Common::upload('profile', UploadedFile::fake()->image('old.png', 10, 10));
        $row = $user->images()->create(['img' => $old]);

        $response = $this->replace($user, $row->id, $this->failingForTheUpload(new \RuntimeException('secret')));

        $this->assertSame(400, $response->getStatusCode());
        $message = (string) $response->getData(true)['message'];
        $this->assertSame(__('api_responses.something_went_wrong'), $message);
        $this->assertStringNotContainsString('secret', (string) $response->getContent());
        $this->assertSame($old, ProfileGallary::whereKey($row->id)->value('img'));
    }

    public function test_a_type_the_upload_does_not_accept_is_answered_in_its_own_words(): void
    {
        $user = User::factory()->create();
        $old = Common::upload('profile', UploadedFile::fake()->image('old.png', 10, 10));
        $row = $user->images()->create(['img' => $old]);

        $response = $this->replace($user, $row->id, $this->failingForTheUpload(null, 'text/plain'));

        $this->assertSame(400, $response->getStatusCode());
        $message = (string) $response->getData(true)['message'];
        $this->assertStringContainsString('Invalid file type. Allowed: image/jpeg', $message);
        $this->assertSame($old, ProfileGallary::whereKey($row->id)->value('img'));
    }
}