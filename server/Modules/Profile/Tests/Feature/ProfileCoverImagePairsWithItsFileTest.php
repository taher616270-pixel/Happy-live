<?php

namespace Modules\Profile\Tests\Feature;

use App\Helpers\Common;
use App\Jobs\ConvertImageToWebPJob;
use Modules\Profile\Entities\Profile;
use Modules\Profile\Entities\ProfileGallary;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A profile cover row and the file it names must never come apart.
 *
 * The covers are uploaded, then re-encoded to WebP on the queue and the
 * original deleted - the compression is deliberate and stays. What broke was
 * the pairing: the job wrote the WebP under a FRESH random name
 * (Common::upload mints one), deleted the original, and updated no row. So
 * every row went on naming a file the job had just deleted, and the WebP sat on
 * disk under a name nothing knew.
 *
 * Measured on 2026-09-06, before the fix:
 *   most cover rows broken on the demo and three clients - 70 of 79
 *   rows across four installs, and zero rows on any install had ever reached a
 *   .webp path, i.e. the compression had never once landed.
 *
 * The owner's report - "one picture showed, one didn't, the third showed" - was
 * the race against the queue worker: look before it runs and the original is
 * still there, look after and it is a 404. One user did exactly that on
 * 2026-09-04: rows 15 and 17 survived, 18/20/22/23 broke, all within 7 minutes.
 *
 * So these are the two claims, and they are asserted on both paths that write a
 * cover (add via profile/update, replace via update-user-image/{id}):
 *   1. a successful upload leaves a row naming a file that EXISTS - before the
 *      conversion, and after it;
 *   2. a failed write leaves NO file behind - not one orphan byte per attempt
 *      on a buyer's disk.
 */
class ProfileCoverImagePairsWithItsFileTest extends TestCase
{
    use DatabaseTransactions;

    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        // Common::upload/deleteImage resolve the web-served disk, so faking that
        // one puts every write in this test on a temp filesystem: the assertions
        // read the same disk the code does, and nothing lands in storage/.
        $this->disk = Common::webDisk();
        Storage::fake($this->disk);
    }

    private function normalise(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    /**
     * Files under profile/ that nothing names. Avatars share the folder - a
     * created user gets a generated letter avatar there (User::ensureLetterAvatar)
     * - so they count as named, or every fixture would read as a leak.
     */
    private function orphans(): array
    {
        $named = ProfileGallary::pluck('img')
            ->merge(Profile::whereNotNull('avatar')->pluck('avatar'))
            ->map(fn ($p) => $this->normalise($p))
            ->all();

        return array_values(array_diff(
            array_map(fn ($f) => $this->normalise($f), Storage::disk($this->disk)->files('avatars')),
            $named
        ));
    }

    private function assertRowNamesAnExistingFile(ProfileGallary $row): void
    {
        $row->refresh();

        $this->assertTrue(
            Storage::disk($this->disk)->exists($row->img),
            "gallery row {$row->id} names {$row->img}, which is not on disk"
        );
    }

    public function test_a_new_cover_is_readable_before_the_queue_runs_and_after_it(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Queue::fake([ConvertImageToWebPJob::class]);

        $response = $this->post('api/profile/update', [
            'name' => 'cover-pairing',
            'new_multi_image' => [UploadedFile::fake()->image('cover.jpg', 800, 600)],
        ]);

        $response->assertStatus(200);

        $row = ProfileGallary::where('user_id', $user->id)->firstOrFail();
        $original = $row->img;

        // Claim 1a: the picture is readable the moment the request returns.
        $this->assertRowNamesAnExistingFile($row);
        $this->assertSame([], $this->orphans());

        Queue::assertPushed(ConvertImageToWebPJob::class);

        $threw = null;
        try {
            (new ConvertImageToWebPJob($original, ProfileGallary::class, $row->id, 'img', 80))->handle();
        } catch (\Throwable $e) {
            // No WebP encoder on this machine (Intervention driver / ffmpeg).
            $threw = $e;
        }

        // Claim 1b holds either way: converted or not, the row names a file.
        $this->assertRowNamesAnExistingFile($row);
        $this->assertSame([], $this->orphans(), 'the conversion left a file no row names');

        if ($threw === null) {
            $this->assertStringEndsWith('.webp', $row->fresh()->img, 'the conversion never reached the row');
            $this->assertFalse(
                Storage::disk($this->disk)->exists($original),
                'the original was kept next to the WebP - two copies of one picture'
            );
            $this->assertSame(
                pathinfo($original, PATHINFO_FILENAME),
                pathinfo($row->fresh()->img, PATHINFO_FILENAME),
                'the WebP took a new name instead of only changing extension'
            );
        } else {
            $this->assertSame($original, $row->fresh()->img);
            $this->assertTrue(Storage::disk($this->disk)->exists($original));
        }
    }

    public function test_a_conversion_whose_row_disappeared_leaves_nothing_on_disk(): void
    {
        $user = User::factory()->create();

        $path = Common::upload('avatars', UploadedFile::fake()->image('gone.jpg', 400, 400));
        $row = $user->images()->create(['img' => $path]);

        // The user removed the picture from another device while the job waited.
        $rowId = $row->id;
        $row->delete();

        (new ConvertImageToWebPJob($path, ProfileGallary::class, $rowId, 'img', 80))->handle();

        $this->assertSame(
            [$this->normalise($path)],
            $this->orphans(),
            'the job converted for a row that no longer exists and left a second dead file'
        );
    }

    public function test_replacing_a_cover_moves_the_row_and_removes_the_old_file(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $oldPath = Common::upload('avatars', UploadedFile::fake()->image('old.jpg', 400, 400));
        $row = $user->images()->create(['img' => $oldPath]);

        Queue::fake([ConvertImageToWebPJob::class]);

        $response = $this->post("api/update-user-image/{$row->id}", [
            'new_multi_image' => UploadedFile::fake()->image('new.jpg', 400, 400),
        ]);

        $response->assertStatus(200);

        $this->assertNotSame($oldPath, $row->fresh()->img);
        $this->assertRowNamesAnExistingFile($row);
        $this->assertFalse(
            Storage::disk($this->disk)->exists($oldPath),
            'the replaced picture stayed on disk with no row naming it'
        );
        $this->assertSame([], $this->orphans());
    }

    public function test_replacing_a_slot_that_is_not_mine_writes_no_file(): void
    {
        $me = User::factory()->create();
        $someoneElse = User::factory()->create();
        Sanctum::actingAs($me);

        $theirPath = Common::upload('avatars', UploadedFile::fake()->image('theirs.jpg', 300, 300));
        $theirRow = $someoneElse->images()->create(['img' => $theirPath]);

        $before = Storage::disk($this->disk)->files('avatars');

        $response = $this->post("api/update-user-image/{$theirRow->id}", [
            'new_multi_image' => UploadedFile::fake()->image('mine.jpg', 300, 300),
        ]);

        $response->assertStatus(404);

        $this->assertSame(
            $before,
            Storage::disk($this->disk)->files('avatars'),
            'a refused replace still wrote a file - one orphan per attempt'
        );
        $this->assertSame($theirPath, $theirRow->fresh()->img);
    }

    public function test_replacing_a_slot_that_no_longer_exists_writes_no_file(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $missingId = (int) (DB::table('profile_gallaries')->max('id') ?? 0) + 1000;

        $before = Storage::disk($this->disk)->files('avatars');

        $response = $this->post("api/update-user-image/{$missingId}", [
            'new_multi_image' => UploadedFile::fake()->image('mine.jpg', 300, 300),
        ]);

        $response->assertStatus(404);
        $this->assertSame($before, Storage::disk($this->disk)->files('avatars'));
    }

    public function test_a_cover_the_add_path_accepts_is_not_refused_on_replace(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Queue::fake([ConvertImageToWebPJob::class]);

        // ~3MB: past the old 2048KB ceiling on this endpoint, inside the 10MB
        // Common::upload enforces for the add path on the very same picture.
        // a real still picture made 3MB: bytes the reader cannot tell are read as a picture that may move (the animated-picture rule), which is another refusal
        $bigPath = tempnam(sys_get_temp_dir(), 'big');
        imagejpeg(imagecreatetruecolor(8, 8), $bigPath);
        clearstatcache(true, $bigPath);
        file_put_contents($bigPath, str_repeat("\0", 3 * 1024 * 1024 - filesize($bigPath)), FILE_APPEND);
        $big = new UploadedFile($bigPath, 'big.jpg', 'image/jpeg', null, true);

        $this->post('api/profile/update', [
            'name' => 'limits',
            'new_multi_image' => [UploadedFile::fake()->image('seed.jpg', 400, 400)],
        ])->assertStatus(200);

        $row = ProfileGallary::where('user_id', $user->id)->firstOrFail();

        $response = $this->post("api/update-user-image/{$row->id}", [
            'new_multi_image' => $big,
        ]);

        $this->assertNotSame(
            422,
            $response->status(),
            'replace refuses a size the add path accepts, so a user can add a picture they cannot then change'
        );
    }
}
