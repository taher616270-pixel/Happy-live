<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Support\Auth\AuthMethodRegistry;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The base asks `login.bind_asks_missing_method` while it binds an identity (POST account/bind) and refuses when the answer is yes.
 * `social_type` is the sign-in features' word (the platform a token belongs to), so this feature answers: a request that names a platform
 * no OPEN method takes asks for a method that does not exist. The cases are the ones that used to be answered "bind successful" with
 * nothing bound: an unknown name, the right name in the wrong case, an add-on that is not installed, one that is switched off.
 */
final class BindAsksMissingMethodTest extends TestCase
{
    use DatabaseTransactions;

    private const CALL = 'login.bind_asks_missing_method';

    private const SWITCHES = ['advanced_login', 'login_apple', 'login_huawei', 'login_facebook'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::SWITCHES as $slug) {
            $this->switchTo($slug, 1);
        }
    }

    protected function tearDown(): void
    {
        foreach (self::SWITCHES as $slug) {
            Cache::forget("app_feature_status_{$slug}");
        }
        parent::tearDown();
    }

    private function switchTo(string $slug, int $status): void
    {
        DB::table('app_features')->updateOrInsert(
            ['slug' => $slug],
            ['name' => $slug, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::forget("app_feature_status_{$slug}");
    }

    /** what the base gets back when it asks about a bind request with this body */
    private function asks(array $body): bool
    {
        return (bool) FeatureCalls::call(self::CALL, null, Request::create('/api/account/bind', 'POST', $body));
    }

    public function test_the_feature_answers_the_call_under_its_own_key(): void
    {
        $this->assertSame('advanced_login', FeatureCalls::registered()[self::CALL] ?? null);
        $this->assertTrue(FeatureCalls::has(self::CALL));
    }

    /** @return array<string, array{0: string}> */
    public static function namesNoOpenMethodHas(): array
    {
        return [
            'an unknown name' => ['myspace'],
            'the right name in capital letters' => ['APPLE'],
            'only the first letter in capitals' => ['Facebook'],
            'a name with a space around it' => [' apple'],
            'Google, which binds with no name at all' => ['google'],
        ];
    }

    #[DataProvider('namesNoOpenMethodHas')]
    public function test_a_name_no_open_method_takes_asks_for_a_method_that_does_not_exist(string $name): void
    {
        $this->assertTrue($this->asks(['social_type' => $name, 'id_token' => 'token']), "'{$name}' is not an open method's name");
    }

    public function test_an_add_on_that_is_not_installed_is_a_method_that_does_not_exist(): void
    {
        $registry = app(AuthMethodRegistry::class);
        $absent = collect(['snapchat', 'tiktok', 'x'])->first(fn (string $type): bool => $registry->find($type) === null);
        if ($absent === null) {
            $this->markTestSkipped('every social add-on is installed and open in this checkout');
        }

        $this->assertTrue($this->asks(['social_type' => $absent, 'id_token' => 'token']), "the add-on '{$absent}' is not installed here");
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function openMethods(): array
    {
        return [
            'Apple' => ['apple', 'login_apple'],
            'Huawei' => ['huawei', 'login_huawei'],
            'Facebook' => ['facebook', 'login_facebook'],
        ];
    }

    #[DataProvider('openMethods')]
    public function test_the_name_of_an_open_method_asks_for_nothing_missing(string $type, string $switch): void
    {
        $this->assertFalse($this->asks(['social_type' => $type, 'id_token' => 'token']), "'{$type}' is open: the method itself judges the token");
        $this->assertTrue(app(AuthMethodRegistry::class)->find($type) !== null, "the {$switch} switch is open, so {$type} is an open method");
    }

    #[DataProvider('openMethods')]
    public function test_an_add_on_switched_off_is_a_method_that_does_not_exist_until_it_is_switched_on(string $type, string $switch): void
    {
        $this->switchTo($switch, 0);
        $this->assertTrue($this->asks(['social_type' => $type, 'id_token' => 'token']), "{$switch} is off: '{$type}' is not an open method");

        $this->switchTo($switch, 1);
        $this->assertFalse($this->asks(['social_type' => $type, 'id_token' => 'token']), "{$switch} is on again");
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function bodiesThatNameNoPlatform(): array
    {
        return [
            'nothing at all' => [[]],
            'an empty name' => [['social_type' => '']],
            'a name of spaces' => [['social_type' => '   ']],
            'a Google token with no name' => [['id_token' => 'token']],
            'a number' => [['phone' => '+201000000000', 'code' => '123456']],
        ];
    }

    #[DataProvider('bodiesThatNameNoPlatform')]
    public function test_a_request_that_names_no_platform_asks_for_nothing_missing(array $body): void
    {
        $this->assertFalse($this->asks($body), 'with no social_type there is no platform to be missing: the methods judge their own fields');
    }

    /** @return array<string, array{0: mixed}> */
    public static function valuesThatAreNotText(): array
    {
        return [
            'a list with an open name in it' => [['apple']],
            'a map' => [['name' => 'apple']],
            'an empty list' => [[]],
        ];
    }

    #[DataProvider('valuesThatAreNotText')]
    public function test_a_value_that_is_not_text_names_no_platform_and_is_refused_without_an_error(mixed $value): void
    {
        $this->assertTrue($this->asks(['social_type' => $value, 'id_token' => 'token']), 'text is the only thing that can name a platform');
    }
}
