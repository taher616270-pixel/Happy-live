<?php

namespace Tests\Feature\Security;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * POST /config/keys-values (auth:sanctum, any logged-in user) denylisted only
 * three third-party provider keys and returned ANY other row from `configs` a caller named.
 * Measured: example_server_secret and example_callback_secret
 * — the credentials this backend presents to a third-party
 * provider — came back with their live values to a plain authenticated
 * user.
 *
 * Fixed with an explicit allowlist (the public_config_keys the installed features register)
 * applied BEFORE the per-request cache key is built and before
 * Common::getConfFromKey runs, so a secret name is filtered out, not looked
 * up and not cached under its own key.
 */
class ConfigKeysValuesAllowListTest extends TestCase
{
    use DatabaseTransactions;

    private const ROUTE = '/api/config/keys-values';

    private function actingUser(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    private function seedConfig(string $name, string $value): void
    {
        Config::updateOrCreate(['name' => $name], ['value' => $value]);
        Cache::forget('all_configs');
    }

    public function test_a_secret_key_is_never_returned(): void
    {
        $this->actingUser();
        $this->seedConfig('example_server_secret', 'live-server-secret');
        $this->seedConfig('example_callback_secret', 'live-callback-secret');

        $response = $this->postJson(self::ROUTE, [
            'keys' => ['example_server_secret', 'example_callback_secret'],
        ]);

        $response->assertOk();
        $data = $response->json('data');

        $this->assertArrayNotHasKey('example_server_secret', $data);
        $this->assertArrayNotHasKey('example_callback_secret', $data);
    }
}
