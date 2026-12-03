<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Contracts\Auth\BindsIdentity;
use App\Contracts\Auth\LoginMethod;
use App\Models\User;
use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * `social_type[]=x` on a bind request puts a list where the platform's name should be text. Every sign-in method reads that field to learn
 * whether the request carries its identity, and none may fall over a list: Apple, Huawei and the OAuth platforms (Facebook, TikTok, X,
 * Snapchat) cast it to text, which raised a PHP error that POST account/bind answered as a generic 407 "something went wrong". A list names
 * no platform, so no method carries it, and the question the base asks about a missing method refuses it (BindAsksMissingMethodTest).
 */
final class BindPlatformThatIsNotTextTest extends TestCase
{
    use DatabaseTransactions;

    private const SWITCHES = ['advanced_login', 'login_apple', 'login_huawei', 'login_facebook'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::SWITCHES as $slug) {
            DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            Cache::forget("app_feature_status_{$slug}");
        }
    }

    /** @return array<string, array{0: string}> the sign-in methods that read the platform out of the request */
    public static function methodsReadingThePlatform(): array
    {
        return [
            'Apple' => ['apple'],
            'Huawei' => ['huawei'],
            'Facebook' => ['facebook'],
            'TikTok' => ['tiktok'],
            'X' => ['x'],
            'Snapchat' => ['snapchat'],
        ];
    }

    /** @return array<string, array{0: mixed}> */
    public static function valuesThatAreNotText(): array
    {
        return [
            'a list' => [['x']],
            'a map' => [['name' => 'x']],
            'a list in a list' => [[['x']]],
            'an empty list' => [[]],
        ];
    }

    private function bindingMethod(string $type): BindsIdentity
    {
        foreach (app(AuthMethodRegistry::class)->registered() as $method) {
            if ($method instanceof LoginMethod && $method instanceof BindsIdentity && $method->type() === $type) {
                return $method;
            }
        }
        $this->markTestSkipped("the {$type} add-on is not installed in this checkout");
    }

    private function body(mixed $platform, array $more = []): Request
    {
        return Request::create('/api/account/bind', 'POST', ['social_type' => $platform, 'id_token' => 'token'] + $more);
    }

    #[DataProvider('methodsReadingThePlatform')]
    public function test_a_method_reads_a_list_in_social_type_as_nobody_s_platform(string $type): void
    {
        $method = $this->bindingMethod($type);

        foreach ([...array_column(self::valuesThatAreNotText(), 0), [$type]] as $value) {
            $this->assertFalse($method->carriesIdentity($this->body($value)), "{$type}: " . json_encode($value) . ' is not text, so it names no platform');
        }
    }

    #[DataProvider('methodsReadingThePlatform')]
    public function test_a_method_binds_nothing_for_a_list_in_social_type(string $type): void
    {
        $method = $this->bindingMethod($type);
        $me = User::factory()->create();

        $this->assertFalse($method->bindIdentity($me, $this->body([$type])), "{$type} binds nothing for a request that names no platform in text");
    }

    #[DataProvider('methodsReadingThePlatform')]
    public function test_a_method_still_carries_its_own_name_in_text(string $type): void
    {
        $this->assertTrue($this->bindingMethod($type)->carriesIdentity($this->body($type)), "{$type} is still the platform named {$type}");
    }

    public function test_no_sign_in_method_falls_over_a_list_in_social_type(): void
    {
        $fell = [];
        foreach (app(AuthMethodRegistry::class)->registered() as $method) {
            if (! $method instanceof BindsIdentity) {
                continue;
            }
            foreach (array_column(self::valuesThatAreNotText(), 0) as $value) {
                try {
                    $method->carriesIdentity($this->body($value));
                } catch (\Throwable $e) {
                    $fell[$method::class] = $e->getMessage();
                }
            }
        }

        $this->assertSame([], $fell, 'a method that reads social_type must treat what is not text as no platform');
    }

    #[DataProvider('valuesThatAreNotText')]
    public function test_the_bind_route_refuses_a_list_in_social_type_with_the_422_of_a_method_that_does_not_exist(mixed $value): void
    {
        $me = User::factory()->create();
        $this->app['auth']->forgetGuards();

        $response = $this->withToken($me->createToken('app')->plainTextToken)->postJson('/api/account/bind', ['social_type' => $value, 'id_token' => 'token']);

        $response->assertStatus(422);
        $this->assertSame('auth.invalid_login_method', $response->json('code'), 'the same refusal the login route gives a type no method serves');
        $this->assertStringNotContainsString((string) __('api_responses.something_went_wrong'), (string) $response->getContent());
    }
}
