<?php

namespace Tests\Feature\Security;

use App\Helpers\Common;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * review round 2.
 *
 * 0f1abfb8 renamed the animation fields one by one; every other upload path
 * still chose the stored name itself: laravel-admin File/Image fields with no
 * name() keep the client's file name, name() closures built on guessExtension()
 * (which answers "svg" / "html" from the content), the admin's own avatar at
 * /admin/auth/setting, and the PUBLIC form submission (UploadedFile::store(),
 * i.e. hashName()). Anything stored as .svg/.html under public storage runs in
 * the panel's origin.
 *
 * The fix is one place: App\Admin\Fields\{File, Image, MultipleFile,
 * MultipleImage} name every upload from its content, whatever the field asked.
 */
class UploadsAreStoredByContentTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(document.domain)"><script>alert(1)</script></svg>';

    private const HTML = '<html><body><script>alert(document.domain)</script></body></html>';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('admin');
        Storage::fake(Common::webDisk());
        Storage::fake('public');
    }

    public function test_a_polyglot_avatar_is_stored_as_what_its_bytes_are(): void
    {
        $adminId = $this->signIn();
        $png = hex2bin('89504e470d0a1a0a') . str_repeat(chr(0), 30) . '<script>alert(1)</script>';

        $this->put('/admin/auth/setting', ['name' => 'karim', 'avatar' => $this->file('pwn.html', $png)]);

        $this->assertSame([], $this->activeContent());
        $avatar = (string) DB::table('admin_users')->where('id', $adminId)->value('avatar');
        $this->assertDoesNotMatchRegularExpression('/\.html?$/i', $avatar);
    }

    /**
     * Nothing in the codebase names a stored upload itself any more: File/Image
     * field names come from App\Admin\Fields, everything else goes through
     * Common::upload() or MediaUploader.
     */
    public function test_no_upload_is_named_by_the_caller(): void
    {
        $patterns = [
            'guessExtension()' => '/->guessExtension\(\)/',
            'getClientOriginalExtension()' => '/->getClientOriginalExtension\(\)/',
            'UploadedFile::store()' => '/\$(file|image|img|upload\w*)->store(Publicly)?\(/',
            'field ->name() closure' => '/->name\((function|fn)\s*\(\s*\$file/',
            '->uniqueName()' => '/->uniqueName\(\)/',
        ];
        // Reads a name/extension for something other than the stored file name.
        $allowed = [
            // name hint for content sniffing / log context only
            'app/Services/Media/MediaTypeDetector.php', 'app/Services/Media/MediaUploader.php',
            'app/Services/Media/MediaFileService.php',
            'app/Rules/ImageSizeRule.php',
            // dead validateUploadedFileType(); its upload() names via storedName()
            // (split from app/helper/helpers.php into app/helper/helpers/*.php, stage 12)
            'app/helper/helpers/media_and_uploads.php',
        ];

        $offenders = [];
        foreach (['app'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $path = str_replace('\\', '/', substr($f->getPathname(), strlen(base_path()) + 1));
                if (! str_ends_with($path, '.php') || in_array($path, $allowed, true) || str_contains($path, '/Tests/')) {
                    continue;
                }
                foreach (file($f->getPathname()) as $n => $line) {
                    if (preg_match('/^\s*(\/\/|\*|#)/', $line)) {
                        continue;
                    }
                    foreach ($patterns as $label => $re) {
                        if (preg_match($re, $line)) {
                            $offenders[] = "{$path}:" . ($n + 1) . " {$label}";
                        }
                    }
                }
            }
        }

        $this->assertSame([], $offenders);
    }

    private function signIn(): int
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'karim-138b-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'karim',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $wildcard = DB::table('admin_permissions')->where('slug', '*')->value('id');
        $this->assertNotNull($wildcard);
        DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $wildcard, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::find($id), 'admin');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        return $id;
    }

    /** A real temp file, so every layer sniffs the actual bytes. */
    private function file(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'karim138');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function activeContent(): array
    {
        $files = [];
        foreach (array_unique(['admin', Common::webDisk(), 'public']) as $disk) {
            foreach (Storage::disk($disk)->allFiles() as $f) {
                if (preg_match('/\.(svgz?|x?html?|xml|js|php\d?|phtml)$/i', $f)) {
                    $files[] = "{$disk}:{$f}";
                }
            }
        }

        return $files;
    }
}
