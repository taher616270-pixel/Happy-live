<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Profile\Services\CoverGallery;
use Tests\TestCase;

/**
 * The profile photo is the base's (avatars/); the cover photos are the profile's own and live in profile/, the prefix of the upload scope the
 * feature declares. Covers uploaded before sit in avatars/: the migration moves their files and rows, and never leaves a row pointing at a
 * file that is not there.
 */
final class CoverPhotosLiveInTheProfileFolderTest extends TestCase
{
    use DatabaseTransactions;

    private string $diskName;

    protected function setUp(): void
    {
        parent::setUp();
        $this->diskName = \App\Services\Media\MediaFileService::webDisk();
        Storage::fake($this->diskName);
    }

    private function migration(): object
    {
        return require base_path('Modules/Profile/Database/Migrations/2026_11_02_130000_move_the_cover_photos_to_the_profile_folder.php');
    }

    public function test_a_new_cover_is_stored_under_profile_and_the_scope_is_declared(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        CoverGallery::add($user, [UploadedFile::fake()->image('c.jpg', 40, 40)]);

        $img = (string) DB::table('profile_gallaries')->where('user_id', $user->id)->value('img');
        $img = str_replace(chr(92), '/', $img);
        $this->assertStringStartsWith('profile/', $img);
        Storage::disk($this->diskName)->assertExists($img);

        $feature = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        $scope = collect($feature['slots']['data']['upload_scopes'])->firstWhere('slug', 'profile_cover');
        $this->assertSame('profile', $scope['prefix']);
    }

    public function test_an_old_cover_moves_with_its_row_and_a_missing_file_leaves_its_row_alone(): void
    {
        $user = User::factory()->create();
        $disk = Storage::disk($this->diskName);
        $disk->put('avatars/old.jpg', 'bytes');
        $moved = DB::table('profile_gallaries')->insertGetId(['user_id' => $user->id, 'img' => 'avatars/old.jpg', 'created_at' => now(), 'updated_at' => now()]);
        $lost = DB::table('profile_gallaries')->insertGetId(['user_id' => $user->id, 'img' => 'avatars/gone.jpg', 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertSame('profile/old.jpg', DB::table('profile_gallaries')->where('id', $moved)->value('img'));
        $disk->assertExists('profile/old.jpg');
        $disk->assertMissing('avatars/old.jpg');
        $this->assertSame('avatars/gone.jpg', DB::table('profile_gallaries')->where('id', $lost)->value('img'));

        $this->migration()->up();
        $this->assertSame('profile/old.jpg', DB::table('profile_gallaries')->where('id', $moved)->value('img'), 'again changes nothing');
    }
}
