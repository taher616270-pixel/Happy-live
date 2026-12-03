<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A block ends the follows of the pair and also refuses a new one, whoever blocked whom: no follows row, a translated refusal. */
final class FollowRefusedBetweenBlockedPairTest extends TestCase
{
    use DatabaseTransactions;

    private function blockedPair(): array
    {
        Cache::flush();
        [$blocker, $blocked] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($blocker);
        $this->postJson('/api/relations/block', ['user_id' => $blocked->id])->assertOk();

        return [$blocker, $blocked];
    }

    public function test_the_blocked_cannot_follow_the_blocker_and_no_row_is_written(): void
    {
        [$blocker, $blocked] = $this->blockedPair();
        Sanctum::actingAs($blocked);

        $this->postJson('/api/relations/follow', ['user_id' => $blocker->id])->assertStatus(403)->assertJsonPath('success', false)
            ->assertJsonPath('message', __('profile::api_responses.cannot_follow_blocked'));

        $this->assertSame(0, DB::table('follows')->whereIn('user_id', [$blocker->id, $blocked->id])->count());
    }

    public function test_the_blocker_cannot_follow_the_blocked_and_the_refusal_is_in_the_request_language(): void
    {
        [$blocker, $blocked] = $this->blockedPair();

        $this->withHeaders(['X-localization' => 'ar'])->postJson('/api/relations/follow', ['user_id' => $blocked->id])->assertStatus(403)
            ->assertJsonPath('message', trans('profile::api_responses.cannot_follow_blocked', [], 'ar'));

        $this->assertSame(0, DB::table('follows')->whereIn('user_id', [$blocker->id, $blocked->id])->count());
        $this->assertStringContainsString('محظور', trans('profile::api_responses.cannot_follow_blocked', [], 'ar'));
    }

    public function test_after_the_unblock_the_follow_goes_through(): void
    {
        [$blocker, $blocked] = $this->blockedPair();
        $this->postJson('/api/relations/unblock', ['user_id' => $blocked->id])->assertOk();

        $this->postJson('/api/relations/follow', ['user_id' => $blocked->id])->assertOk();

        $this->assertSame(1, DB::table('follows')->where('user_id', $blocker->id)->where('followed_user_id', $blocked->id)->count());
    }
}
