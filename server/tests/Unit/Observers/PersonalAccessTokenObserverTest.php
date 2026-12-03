<?php

namespace Tests\Unit\Observers;

use App\Observers\PersonalAccessTokenObserver;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Unit Test: App\Observers\PersonalAccessTokenObserver
 *
 * The observer is the single point that keeps latest_token_id_{userId} in sync
 * with token creation/deletion, so CheckLatestToken can enforce single-device
 * login from cache. These tests touch only the cache (no DB).
 */
class PersonalAccessTokenObserverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /**
     * A token shaped like the ones Sanctum actually mints.
     *
     * `abilities` is not decoration here: the observer now gates on
     * DeviceSessionTokens::isSession(), which calls Sanctum's
     * PersonalAccessToken::can() -> in_array('*', $this->abilities). A fixture
     * that omitted the column left that cast null and the three cases below
     * died with "in_array(): Argument #2 ($haystack) must be of type array,
     * null given" (vendor/laravel/sanctum/src/PersonalAccessToken.php:79) --
     * a fixture that had not followed the observer, not a defect in it.
     *
     * $abilities is a parameter so a service token (no '*') can prove the
     * other half of the gate.
     */
    private function token(int $id, ?int $tokenableId, array $abilities = ['*']): PersonalAccessToken
    {
        $token = new PersonalAccessToken();
        $token->forceFill([
            'id' => $id,
            'tokenable_id' => $tokenableId,
            'abilities' => $abilities,
        ]);

        return $token;
    }

    public function test_created_caches_new_token_as_latest(): void
    {
        (new PersonalAccessTokenObserver())->created($this->token(777, 42));

        $this->assertSame(777, Cache::get('latest_token_id_42'));
    }

}
