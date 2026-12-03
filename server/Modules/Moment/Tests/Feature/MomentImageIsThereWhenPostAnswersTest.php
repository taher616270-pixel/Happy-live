<?php

namespace Modules\Moment\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The phone lists the moments again the moment the post answers. On a server with a queue worker the picture used to be put in the gallery
 * by a job after the answer, so that first list had the text and no picture (found on a phone, 2026-11-06). The picture is stored
 * before the answer now; a null queue (jobs dropped, nobody working) stands for the worker that has not got to it yet.
 */
class MomentImageIsThereWhenPostAnswersTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        config(['queue.default' => 'null', 'queue.connections.null' => ['driver' => 'null']]);
        Storage::fake('public');
    }

    public function test_the_first_list_after_the_post_carries_the_picture(): void
    {
        $me = $this->appUser();
        Sanctum::actingAs($me);

        $this->withHeaders(['Accept' => 'application/json'])
            ->post('/api/moment', ['contacts' => 'with a picture', 'multi_image' => [UploadedFile::fake()->image('a.png', 20, 20)]])
            ->assertOk()->assertJsonPath('success', true);

        $rows = $this->withHeaders(['Accept' => 'application/json'])->getJson('/api/moment?type=1&page=1&user_id=')->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertCount(1, $rows[0]['images'], 'the list that follows the post has the text and not the picture');
        $this->assertNotSame('', (string) $rows[0]['images'][0]['image']);
        $this->assertSame(20, $rows[0]['width'], 'the card is laid out from the picture size before the picture loads');
        $this->assertSame(20, $rows[0]['height']);
    }
}
