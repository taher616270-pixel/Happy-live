<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\Setting;
use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\AdvancedLogin\Contracts\HasSetupGuide;
use Tests\TestCase;

/** The four OAuth-code sign-ins answer the HasSetupGuide contract: the steps, the Redirect URI to copy and the test of the connection. */
final class SocialMethodsSetupGuideTest extends TestCase
{
    use DatabaseTransactions;

    private const KEYS = [
        'facebook' => ['facebook_app_id', 'facebook_app_secret'],
        'tiktok' => ['tiktok_client_key', 'tiktok_client_secret'],
        'x' => ['x_client_id', 'x_client_secret'],
        'snapchat' => ['snapchat_client_id', 'snapchat_client_secret'],
    ];

    private function method(string $type): HasSetupGuide
    {
        $method = collect(app(AuthMethodRegistry::class)->registered())->first(fn ($m) => $m->type() === $type);
        $this->assertInstanceOf(HasSetupGuide::class, $method, $type . ' is not registered with a setup guide');

        return $method;
    }

    private function save(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        \App\Helpers\Common::forgetSettingCaches($key);
    }

    private function platformAnswers(string $body, int $status): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response($body, $status)]);
    }

    public function test_every_social_method_has_four_steps_and_its_own_redirect_uri_to_copy(): void
    {
        foreach (array_keys(self::KEYS) as $type) {
            $guide = $this->method($type)->setupGuide();

            $this->assertCount(4, $guide['steps'], $type);
            $this->assertStringStartsWith('https://', $guide['url'], $type);
            $this->assertSame(url('/api/login-social/' . $type . '/callback'), $guide['copy'][0]['value'], $type);
        }
    }

    public function test_the_test_refuses_until_both_values_are_saved_and_accepts_when_the_platform_answers(): void
    {
        foreach (self::KEYS as $type => [$id, $secret]) {
            Cache::flush();
            $this->save($id, '');
            $this->save($secret, '');
            $this->platformAnswers('ok', 200);
            $this->assertFalse($this->method($type)->testConnection()['ok'], $type . ' empty');

            $this->save($id, 'the-id');
            $this->save($secret, 'the-secret');
            $this->assertTrue($this->method($type)->testConnection()['ok'], $type . ' saved');

            $this->platformAnswers('down', 503);
            $this->assertFalse($this->method($type)->testConnection()['ok'], $type . ' platform down');
        }
    }
}
