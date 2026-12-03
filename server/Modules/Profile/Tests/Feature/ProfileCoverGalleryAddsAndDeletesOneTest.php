<?php

namespace Modules\Profile\Tests\Feature;

use App\Helpers\Common;
use App\Jobs\ConvertImageToWebPJob;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Entities\ProfileGallary;
use Tests\TestCase;

/**
 * picking a cover photo, saving, and picking another from the same screen put the second where the first was, and one
 * delete took two photos. The cause was the contract: every save carried the whole list of paths the phone believed it held
 * (`old_multi_image`) and the server deleted every row whose path was not in it. The WebP job renames a row's file after the upload, so a
 * list that is one save old names paths that no longer exist, and the rows behind them were deleted with the one the user chose.
 *
 * So a photo is now added by sending only the new file, and removed by naming its id (`delete_multi_image[]`): nothing is deleted by being
 * left out of a list, and only the caller's own rows can be named.
 */
class ProfileCoverGalleryAddsAndDeletesOneTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Storage::fake(Common::webDisk());
        Queue::fake([ConvertImageToWebPJob::class]);
    }

    private function save(array $body)
    {
        return $this->post('api/profile/update', $body + ['name' => 'Cover Walker'], ['Accept' => 'application/json']);
    }

    private function row(User $u, string $name): ProfileGallary
    {
        return $u->images()->create(['img' => Common::upload('avatars', UploadedFile::fake()->image($name, 200, 200))]);
    }

    public function test_two_saves_in_a_row_add_two_and_the_answer_lists_both(): void
    {
        $me = User::factory()->create();
        Sanctum::actingAs($me);

        $first = $this->save(['new_multi_image' => [UploadedFile::fake()->image('a.jpg', 300, 300)]])->assertOk();
        $this->assertCount(1, $first->json('data.multi_images'));

        $second = $this->save(['new_multi_image' => [UploadedFile::fake()->image('b.jpg', 300, 300)]])->assertOk();

        $this->assertSame(2, ProfileGallary::where('user_id', $me->id)->count());
        $this->assertCount(2, $second->json('data.multi_images'), 'the answer to the save is the gallery after it, with both photos');
        $this->assertNotNull($second->json('data.multi_images.0.id'));
    }

    public function test_several_photos_in_one_save_are_all_added(): void
    {
        $me = User::factory()->create();
        Sanctum::actingAs($me);

        $this->save(['new_multi_image' => [
            UploadedFile::fake()->image('a.jpg', 300, 300),
            UploadedFile::fake()->image('b.jpg', 300, 300),
            UploadedFile::fake()->image('c.jpg', 300, 300),
        ]])->assertOk();

        $this->assertSame(3, ProfileGallary::where('user_id', $me->id)->count());
    }

    public function test_delete_by_id_removes_that_photo_only_even_when_another_was_renamed_by_the_webp_job(): void
    {
        $me = User::factory()->create();
        Sanctum::actingAs($me);
        $a = $this->row($me, 'a.jpg');
        $b = $this->row($me, 'b.jpg');
        $c = $this->row($me, 'c.jpg');
        $oldA = $a->img;
        // the conversion renamed b after the phone last heard of it
        $renamed = 'avatars/b-converted.webp';
        Storage::disk(Common::webDisk())->put($renamed, 'x');
        Storage::disk(Common::webDisk())->delete($b->img);
        $b->update(['img' => $renamed]);

        $res = $this->save(['delete_multi_image' => [$a->id]])->assertOk();

        $this->assertNull(ProfileGallary::find($a->id), 'the chosen photo is gone');
        $this->assertNotNull(ProfileGallary::find($b->id), 'the renamed photo stays');
        $this->assertNotNull(ProfileGallary::find($c->id), 'the third stays');
        $this->assertFalse(Storage::disk(Common::webDisk())->exists($oldA), 'the chosen photo file is removed from the disk');
        $this->assertCount(2, $res->json('data.multi_images'));
    }

    public function test_a_save_without_a_list_deletes_nothing(): void
    {
        $me = User::factory()->create();
        Sanctum::actingAs($me);
        $this->row($me, 'a.jpg');
        $this->row($me, 'b.jpg');

        $this->save(['bio' => 'hello'])->assertOk();

        $this->assertSame(2, ProfileGallary::where('user_id', $me->id)->count());
    }

    public function test_someone_elses_photo_cannot_be_named_for_deletion(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $theirs = $this->row($other, 't.jpg');
        Sanctum::actingAs($me);

        $this->save(['delete_multi_image' => [$theirs->id]])->assertOk();

        $this->assertNotNull(ProfileGallary::find($theirs->id));
        $this->assertTrue(Storage::disk(Common::webDisk())->exists($theirs->img));
    }
}
