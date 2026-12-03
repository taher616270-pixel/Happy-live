<?php

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\LoginApple\Tests\Support\FakesAppleToken;
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Tests\TestCase;

/**
 * A NEW account made through Google, Apple or Huawei goes through the base's device guard (AuthService::guardNewAccountDevice): a full
 * device cannot open one more, and a request naming no usable device opens none. Signing in to an account that exists is exempt.
 */
class LoginProvidersDeviceGuardTest extends TestCase
{
    use DatabaseTransactions;
    use FakesAppleToken;
    use FakesGoogleToken;

    private const DEVICE = 'device-guard-shared-phone';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::updateOrCreate(['key' => 'register_account'], ['value' => '2']);
        config(['app.google_client_id' => 'configured-for-this-test', 'apple.apple_client_id' => 'com.our.app']);
        Setting::updateOrCreate(['key' => 'apple_client_id'], ['value' => 'com.our.app']);
        User::factory()->count(2)->create(['device_token' => self::DEVICE]);
    }

    /** @return array<string, array{0: string}> */
    public static function providers(): array
    {
        return ['google' => ['google'], 'apple' => ['apple'], 'huawei' => ['huawei']];
    }

    /** @return array{0: array<string, mixed>, 1: string, 2: string} body, the column that names the account, its value */
    private function newIdentity(string $provider): array
    {
        $id = $provider . '-' . uniqid();
        if ($provider === 'google') {
            $this->fakeGoogleToken(['sub' => $id, 'email_verified' => false]);

            return [['type' => 'google', 'id_token' => 'x', 'google_id' => $id, 'name' => 'G'], 'google_id', $id];
        }
        if ($provider === 'apple') {
            $this->fakeAppleToken((object) ['sub' => $id, 'aud' => 'com.our.app', 'iss' => 'https://appleid.apple.com']);

            return [['type' => 'apple', 'id_token' => 'x'], 'apple_id', $id];
        }
        config(['loginhuawei.client_id' => 'our-huawei-app']);
        Http::fake(['oauth-login.cloud.huawei.com/*' => Http::response(['union_id' => $id, 'aud' => 'our-huawei-app'])]);

        return [['type' => 'huawei', 'huawei_id' => $id, 'id_token' => 'x', 'name' => 'H'], 'huawei_id', $id];
    }

    /**
     * @dataProvider providers
     */
    public function test_a_full_device_cannot_open_one_more_account(string $provider): void
    {
        [$body, $column, $id] = $this->newIdentity($provider);

        $r = $this->withHeaders(['X-Device-Token' => self::DEVICE])->postJson('/api/auth/login', $body);

        $r->assertStatus(422);
        $this->assertDatabaseMissing('users', [$column => $id]);
        $this->assertSame(2, User::where('device_token', self::DEVICE)->count());
    }

    /**
     * @dataProvider providers
     */
    public function test_a_request_naming_no_device_opens_no_account(string $provider): void
    {
        [$body, $column, $id] = $this->newIdentity($provider);

        $this->postJson('/api/auth/login', $body)->assertStatus(422);
        $this->assertDatabaseMissing('users', [$column => $id]);
    }

    /**
     * @dataProvider providers
     */
    public function test_an_account_that_exists_signs_in_from_a_full_device(string $provider): void
    {
        [$body, $column, $id] = $this->newIdentity($provider);
        User::factory()->create([$column => $id, 'device_token' => self::DEVICE]);

        $this->withHeaders(['X-Device-Token' => self::DEVICE])->postJson('/api/auth/login', $body)->assertOk();
    }
}
