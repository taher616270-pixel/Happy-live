<?php

namespace Modules\AdvancedLogin\Tests\Feature\Security;

use App\Domain\Repositories\UserRepository;
use App\Domain\Services\AuthService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#302 (adversarial re-review).
 *
 * AuthService::loginWithGoogle() (#321) refuses when google_client_id is
 * blank, because Google_Client's own audience check is a silent no-op
 * without one. Recall's google branch called the same verifier but never
 * carried the same guard, so on an install that never configured a Google
 * client id, recall would have accepted a token minted for ANY Google app.
 */
class RecallGoogleBlankClientIdGuardTest extends TestCase
{
    use DatabaseTransactions;
    use FakesGoogleToken;

    private const URL = '/api/auth/recall-account';

    public function test_recall_refuses_when_google_client_id_is_not_configured(): void
    {
        config(['app.google_client_id' => '']);

        $this->fakeGoogleToken(['sub' => 'some-sub']);

        $victimId = User::factory()->create(['google_id' => 'some-sub'])->id;
        User::find($victimId)->delete();

        $response = $this->postJson(self::URL, [
            'type'     => 'google',
            'id_token' => 'irrelevant-the-verifier-is-mocked',
        ]);

        $response->assertStatus(422);
        $this->assertNotNull(User::onlyTrashed()->find($victimId));
    }
}
