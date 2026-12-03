<?php

namespace Tests\Feature\Uploads;

use App\Support\Uploads\ActiveContent;
use App\Support\Uploads\PresignedUpload;
use App\Support\Uploads\StoredFile;
use App\Support\Uploads\UnknownUploadScope;
use App\Support\Uploads\UploadMimes;
use App\Support\Uploads\UploadRejected;
use App\Support\Uploads\UploadScope;
use App\Support\Uploads\UploadScopes;
use App\Support\Uploads\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * UP-1: Uploads::store / Uploads::presign over a declared UploadScope (sig/F3F4).
 * The security cases build the broken shape for real (PHP in a .png, svg called .jpg) - nothing here only reads source text.
 */
class UploadsTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        UploadScopes::flush();
        Storage::fake('public');
        config(['filesystems.disks.public.driver' => 'local']);
    }

    protected function tearDown(): void
    {
        UploadScopes::flush();
        parent::tearDown();
    }

    private function scope(array $mimes = ['image/png'], int $max = 1048576, string $slug = 'shop_image', string $prefix = 'shop'): UploadScope
    {
        return UploadScopes::register(new UploadScope($slug, $max, $mimes, $prefix));
    }

    private function file(string $bytes, string $name): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'up1');
        file_put_contents($tmp, $bytes);

        return new UploadedFile($tmp, $name, null, null, true);
    }

    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    /** @return array<string, array{string}> a full, valid PNG followed by active content */
    public static function activeTails(): array
    {
        $o = '<' . '?';

        return [
            'php lower' => [$o . 'php echo 1;'],
            'php upper' => [$o . 'PHP echo 1;'],
            'php mixed' => [$o . 'Php echo 1;'],
            'echo tag' => [$o . '= 1 ?>'],
            'html' => ['<html><body>x</body></html>'],
            'script upper' => ['<SCRIPT>alert(1)</SCRIPT>'],
            'svg' => ['<svg onload=alert(1)>'],
            'doctype' => ['<!DOCTYPE html>'],
            'xml' => [$o . 'xml version="1.0"?>'],
        ];
    }

    /** @dataProvider activeTails */
    public function test_both_doors_refuse_a_valid_png_followed_by_active_content(string $tail): void
    {
        $scope = $this->scope();
        $bytes = base64_decode(self::PNG) . "\n" . $tail;

        try {
            Uploads::store($this->file($bytes, 'a.png'), $scope);
            $this->fail('store accepted a PNG followed by active content');
        } catch (UploadRejected) {
            $this->assertSame([], Storage::disk('public')->allFiles());
        }

        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create());
        $p = Uploads::presign($scope, 'a.png', 'image/png');
        $this->call('PUT', $p->url, [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], $bytes)->assertStatus(422);
    }
}
