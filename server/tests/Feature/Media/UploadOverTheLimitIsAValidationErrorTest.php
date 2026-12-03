<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Helpers\Common;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A file over the limit is refused as the user's input (422 on the field), never a 500: a panel form goes back with the message under
 * the field, an api/* request answers the JSON 422. The limit itself (10MB by default, the caller's own when it passes one) is checked
 * before anything is stored, and a file of exactly the limit passes.
 */
final class UploadOverTheLimitIsAValidationErrorTest extends TestCase
{
    private const LIMIT = 10 * 1024 * 1024;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(\App\Services\Media\MediaFileService::webDisk());

        $upload = function () {
            return response()->json(['path' => Common::upload('t', request()->file('banner'))]);
        };
        Route::middleware('web')->post('/admin/_media-limit-test', $upload);
        Route::post('/api/_media-limit-test', $upload);
    }

    /** a real PNG padded to exactly $bytes, so the size is the real one and the mime is detected from the content */
    private function png(int $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'lim');
        $im = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        file_put_contents($path, $png . str_repeat("\0", $bytes - strlen($png)));
        clearstatcache(true, $path);
        $this->assertSame($bytes, filesize($path));

        return new UploadedFile($path, 'a.png', 'image/png', null, true);
    }

    public function test_the_panel_form_goes_back_with_the_error_under_the_field(): void
    {
        $r = $this->from('/admin/back')->post('/admin/_media-limit-test', ['banner' => $this->png(self::LIMIT + 1)]);

        $r->assertStatus(302)->assertRedirect('/admin/back')->assertSessionHasErrors(['banner']);
        $this->assertStringContainsString('10MB', session('errors')->first('banner'));
    }

    public function test_the_api_answers_a_json_422_naming_the_limit(): void
    {
        $r = $this->postJson('/api/_media-limit-test', ['banner' => $this->png(self::LIMIT + 1)]);

        $r->assertStatus(422);
        $this->assertStringContainsString('10MB', $r->getContent());
        $this->assertArrayHasKey('banner', $r->json('fields') ?? $r->json('data') ?? []);
    }

    public function test_a_file_of_exactly_the_limit_passes(): void
    {
        $r = $this->postJson('/api/_media-limit-test', ['banner' => $this->png(self::LIMIT)]);

        $r->assertOk();
        Storage::disk(\App\Services\Media\MediaFileService::webDisk())->assertExists($r->json('path'));
    }

    public function test_the_callers_own_limit_is_the_one_named(): void
    {
        $file = $this->png(3 * 1024 * 1024);
        try {
            Common::upload('t', $file, null, [], 2);
            $this->fail('3MB over a 2MB limit must be refused');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('2MB', $e->errors()['file'][0]);
        }
    }

    public function test_the_profile_picture_upload_refuses_the_same_way(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        \App\Services\Media\MediaFileService::uploadProfileUser('p', $this->png(self::LIMIT + 1), 1, 1);
    }

    public function test_the_profile_picture_of_exactly_the_limit_passes(): void
    {
        $path = \App\Services\Media\MediaFileService::uploadProfileUser('p', $this->png(self::LIMIT), 1, 1);
        $this->assertNotEmpty($path);
    }

    public function test_the_error_names_the_array_element_that_was_too_big(): void
    {
        Route::middleware('web')->post('/admin/_media-limit-array', function () {
            foreach (request()->file('files') as $f) {
                Common::upload('t', $f);
            }
        });
        $r = $this->from('/admin/back')->post('/admin/_media-limit-array', ['files' => [$this->png(1024), $this->png(2048), $this->png(self::LIMIT + 1)]]);

        $r->assertStatus(302)->assertSessionHasErrors(['files.2']);
        $this->assertFalse(session('errors')->has('files.0'));
        $this->assertFalse(session('errors')->has('files.1'));
    }

    public function test_the_error_names_a_nested_field(): void
    {
        Route::middleware('web')->post('/admin/_media-limit-nested', function () {
            Common::upload('t', request()->file('form')['icons']['small']);
        });
        $r = $this->from('/admin/back')->post('/admin/_media-limit-nested', ['form' => ['icons' => ['small' => $this->png(self::LIMIT + 1)]]]);

        $r->assertSessionHasErrors(['form.icons.small']);
    }
}
