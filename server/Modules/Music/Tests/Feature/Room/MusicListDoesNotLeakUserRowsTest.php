<?php

namespace Modules\Music\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Music\Entities\Music;
use Tests\TestCase;

/**
 * Security audit 2026-10-11, item 7: GET api/music/all returned each uploader as
 * a whole User row (phone, email, tokens, balances) to every signed-in user.
 */
class MusicListDoesNotLeakUserRowsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'music'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    public function test_the_uploader_is_an_allow_list_not_the_user_row(): void
    {
        $uploader = User::factory()->create([
            'email' => 'secret-uploader@example.test',
            'phone' => '+201000000123',
            'device_token' => 'fcm-secret-token-xyz',
        ]);
        $music = Music::create([
            'user_id' => $uploader->id,
            'url' => 'pre-sign/leak-check.mp3',
            'name' => 'leak-check',
        ]);

        Sanctum::actingAs(User::factory()->create());

        $response = $this->withoutExceptionHandling()->getJson('api/music/all');
        $response->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $music->id);
        $this->assertNotNull($row, 'the track is missing from the list');
        $this->assertSame(['id', 'name', 'uid'], array_keys($row['user']));
        $this->assertSame($uploader->id, $row['user']['id']);

        $body = $response->getContent();
        foreach (['secret-uploader@example.test', '201000000123', 'fcm-secret-token-xyz'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
    }
}
