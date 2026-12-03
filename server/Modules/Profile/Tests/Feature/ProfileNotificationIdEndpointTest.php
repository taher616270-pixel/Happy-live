<?php

namespace Modules\Profile\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * #661: POST api/profile/notification-id - the app's mid-session FCM token sync.
 */
class ProfileNotificationIdEndpointTest extends TestCase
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
    }

    public function test_writes_token_for_the_current_user_only(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $other->forceFill(['notification_id' => 'other-token'])->save();
        Sanctum::actingAs($me);

        $this->postJson('api/profile/notification-id', [
            'notification_id' => 'new-token',
            'device_token' => 'dev-1',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame('new-token', User::find($me->id)->notification_id);
        $this->assertSame('other-token', User::find($other->id)->notification_id);
    }

    public function test_rejects_unauthenticated(): void
    {
        $this->postJson('api/profile/notification-id', ['notification_id' => 'x'])
            ->assertStatus(401);
    }

    public function test_rejects_missing_empty_and_oversized_token(): void
    {
        $me = User::factory()->create();
        $me->forceFill(['notification_id' => 'keep'])->save();
        Sanctum::actingAs($me);

        $this->postJson('api/profile/notification-id', [])->assertStatus(422);
        $this->postJson('api/profile/notification-id', ['notification_id' => ''])->assertStatus(422);
        $this->postJson('api/profile/notification-id', ['notification_id' => str_repeat('a', 256)])->assertStatus(422);

        $this->assertSame('keep', User::find($me->id)->notification_id);
    }

    public function test_user_id_in_body_is_ignored(): void
    {
        $me = User::factory()->create();
        $victim = User::factory()->create();
        $victim->forceFill(['notification_id' => 'victim-token'])->save();
        Sanctum::actingAs($me);

        $this->postJson('api/profile/notification-id', [
            'notification_id' => 'attacker-token',
            'user_id' => $victim->id,
            'id' => $victim->id,
        ])->assertOk();

        $this->assertSame('victim-token', User::find($victim->id)->notification_id);
        $this->assertSame('attacker-token', User::find($me->id)->notification_id);
    }
}
