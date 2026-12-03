<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Each person in the visitors and the relations lists shows the badge of the SENDER ladder at his sender level and the badge of the
 * RECEIVER ladder at his receiver level. The two ladders hold different pictures for different levels, so a swapped pair (the sender
 * badges handed over as the receiver ones) shows the wrong picture, or none.
 */
final class PeopleListsShowTheRightLevelBadgesTest extends TestCase
{
    use \Modules\Profile\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    private function tier(int $type, int $level, string $img): void
    {
        DB::table('level_tiers')->insert(['type' => $type, 'img' => $img, 'exp' => $level, 'level' => $level, 'di' => 0, 'co' => 0, 'name' => $img, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function person(): array
    {
        $this->requireFeatures('Levels');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        $this->tier(2, 990011, 'sender-990011.png');
        $this->tier(1, 990022, 'receiver-990022.png');
        $this->tier(2, 990033, 'sender-990033.png');
        $this->tier(1, 990044, 'receiver-990044.png');
        $me = User::factory()->create(['is_logout' => 0]);
        $other = User::factory()->create(['is_logout' => 0, 'total_sender_level' => 990011, 'total_received_level' => 990022]);
        Sanctum::actingAs($me);

        return [$me, $other];
    }

    public function test_a_visitor_shows_his_own_two_badges(): void
    {
        [$me, $visitor] = $this->person();
        DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $visitor->id, 'created_at' => now(), 'updated_at' => now()]);

        $row = $this->getJson('/api/profile/visitors')->assertOk()->json('data.0') ?? $this->getJson('/api/profile/visitors')->json('data.data.0');

        $this->assertSame($visitor->id, $row['id']);
        $this->assertSame('sender-990011.png', $row['level']['sender_img']);
        $this->assertSame('receiver-990022.png', $row['level']['receiver_img']);
    }

    public function test_a_followed_person_shows_his_own_two_badges(): void
    {
        [$me, $other] = $this->person();
        DB::table('follows')->insert(['user_id' => $me->id, 'followed_user_id' => $other->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $row = $this->getJson('/api/relations?type=1')->assertOk()->json('data.0') ?? $this->getJson('/api/relations?type=1')->json('data.data.0');

        $this->assertSame($other->id, $row['id']);
        $this->assertSame('sender-990011.png', $row['level']['sender_img']);
        $this->assertSame('receiver-990022.png', $row['level']['receiver_img']);
    }
}
