<?php

namespace Modules\Family\Tests\Feature;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Family\Entities\Family;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * An image over the upload limit is the user's input: create and edit answer 422 with the words that name the size (the ValidationException
 * message), not the generic "something went wrong", and nothing is created, charged or changed.
 */
class FamilyOverSizedImageIsRefusedWithItsWordsTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private const LIMIT = 10 * 1024 * 1024;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        Storage::fake(\App\Services\Media\MediaFileService::webDisk());
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Config::query()->updateOrCreate(['name' => 'family_price'], ['value' => '1000']);
        Cache::forget('all_configs');
    }

    private function bigPng(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'fam');
        $im = imagecreatetruecolor(2, 2);
        imagepng($im, $path);
        file_put_contents($path, str_repeat("\0", self::LIMIT + 1 - filesize($path)), FILE_APPEND);

        return new UploadedFile($path, 'a.png', 'image/png', null, true);
    }

    private function user(): User
    {
        $u = $this->appUser();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 1000000]);

        return $u->fresh();
    }

    public function test_create_names_the_size_and_creates_nothing(): void
    {
        $u = $this->user();
        Sanctum::actingAs($u);

        $r = $this->post('/api/families/create', ['name' => 'big-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'image' => $this->bigPng()], ['Accept' => 'application/json']);

        $r->assertStatus(422);
        $this->assertStringContainsString('10MB', (string) $r->json('message'));
        $this->assertStringNotContainsString('went wrong', strtolower((string) $r->json('message')));
        $this->assertSame(0, DB::table('families')->where('user_id', $u->id)->count());
        $this->assertSame(1000000, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
    }

    public function test_edit_names_the_size_and_changes_nothing(): void
    {
        $u = $this->user();
        $f = Family::query()->create(['name' => 'orig-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $u->id, 'num' => 20, 'image' => 'old.png']);
        Sanctum::actingAs($u);

        $r = $this->post('/api/families/edit/' . $f->id, ['name' => 'renamed', 'image' => $this->bigPng()], ['Accept' => 'application/json']);

        $r->assertStatus(422);
        $this->assertStringContainsString('10MB', (string) $r->json('message'));
        $fresh = $f->fresh();
        $this->assertSame($f->name, $fresh->name);
        $this->assertSame('old.png', $fresh->image);
    }

    public function test_an_internal_failure_still_answers_the_generic_words(): void
    {
        $u = $this->user();
        $f = Family::query()->create(['name' => 'orig-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $u->id, 'num' => 20, 'image' => 'old.png']);
        Family::saving(function () {
            throw new \RuntimeException('secret internals');
        });
        Sanctum::actingAs($u);

        $r = $this->post('/api/families/edit/' . $f->id, ['name' => 'renamed'], ['Accept' => 'application/json']);

        $r->assertStatus(422);
        $this->assertStringNotContainsString('secret internals', $r->getContent());
        Family::flushEventListeners();
    }
}
