<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Support\UserPayload;
use App\Support\VersionPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * POST api/config/app-check answers everyone. Besides the features' VersionPayload parts, a feature adds keys inside cache_update through
 * UserPayload::extend('app_check_cache', ...), and that path went out without the secret filter. And a part that returned an object (stdClass, a
 * collection, a JsonResource) went out unfiltered at any depth. Now the whole answer passes the filter, whatever a feature returns.
 */
final class AppCheckAnswerCarriesNoSecretTest extends TestCase
{
    use DatabaseTransactions;

    private mixed $extras;

    private mixed $parts;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->extras = $this->prop(UserPayload::class, 'extras')->getValue();
        $this->parts = $this->prop(VersionPayload::class, 'parts')->getValue();
    }

    protected function tearDown(): void
    {
        $this->prop(UserPayload::class, 'extras')->setValue(null, $this->extras);
        $this->prop(VersionPayload::class, 'parts')->setValue(null, $this->parts);
        parent::tearDown();
    }

    private function prop(string $class, string $name): \ReflectionProperty
    {
        $p = new \ReflectionProperty($class, $name);
        $p->setAccessible(true);

        return $p;
    }

    private function appCheck(): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk();
    }

    public function test_the_extras_a_feature_adds_to_cache_update_lose_their_secrets(): void
    {
        UserPayload::extend('app_check_cache', 'jt_secret_extras', fn (): array => [
            'jt_flag' => true,
            'jt_app_sign' => 'LEAK-1',
            'jt_block' => ['clientSecret' => 'LEAK-2', 'shown' => 'yes'],
            'jt_object' => (object) ['hmac' => 'LEAK-3', 'shown' => 'yes'],
        ]);

        $answer = $this->appCheck()->json();

        $this->assertTrue($answer['cache_update']['jt_flag']);
        $this->assertArrayNotHasKey('jt_app_sign', $answer['cache_update']);
        $this->assertSame(['shown' => 'yes'], $answer['cache_update']['jt_block']);
        $this->assertSame(['shown' => 'yes'], $answer['cache_update']['jt_object']);
        $this->assertStringNotContainsString('LEAK', json_encode($answer));
    }

    public function test_a_part_that_returns_an_object_loses_its_secrets_and_keeps_its_shape(): void
    {
        VersionPayload::register('jt_std', 'jt_feature', fn (): object => (object) ['api_key' => 'LEAK-4', 'nested' => (object) ['salt' => 'LEAK-5', 'ok' => 1]], public: true);
        VersionPayload::register('jt_collection', 'jt_feature', fn () => collect(['license_key' => 'LEAK-6', 'ok' => 2]), public: true);
        VersionPayload::register('jt_resource', 'jt_feature', fn () => new JsonResource(['signature' => 'LEAK-7', 'ok' => 3]), public: true);
        VersionPayload::register('jt_empty', 'jt_feature', fn (): object => (object) ['encryption_key' => 'LEAK-8'], public: true);

        $response = $this->appCheck();
        $answer = $response->json();

        $this->assertSame(['nested' => ['ok' => 1]], $answer['jt_std']);
        $this->assertSame(['ok' => 2], $answer['jt_collection']);
        $this->assertSame(['ok' => 3], $answer['jt_resource']);
        $this->assertStringContainsString('"jt_empty":{}', $response->getContent(), 'an object left empty is still an object');
        $this->assertStringNotContainsString('LEAK', $response->getContent());
    }

    public function test_the_filter_keeps_the_json_shape_a_list_stays_a_list_and_a_map_stays_a_map(): void
    {
        VersionPayload::register('jt_empty_collection', 'jt_feature', fn () => collect(), public: true);
        VersionPayload::register('jt_empty_resources', 'jt_feature', fn () => JsonResource::collection([]), public: true);
        VersionPayload::register('jt_empty_array', 'jt_feature', fn (): array => [], public: true);
        VersionPayload::register('jt_list', 'jt_feature', fn () => collect([1, 2]), public: true);
        VersionPayload::register('jt_empty_object', 'jt_feature', fn (): object => (object) [], public: true);
        VersionPayload::register('jt_map_emptied', 'jt_feature', fn (): array => ['app_secret' => 'LEAK-9'], public: true);

        $body = $this->appCheck()->getContent();

        $this->assertStringContainsString('"jt_empty_collection":[]', $body, 'an empty Collection is still a list');
        $this->assertStringContainsString('"jt_empty_resources":[]', $body, 'an empty resource collection is still a list');
        $this->assertStringContainsString('"jt_empty_array":[]', $body);
        $this->assertStringContainsString('"jt_list":[1,2]', $body);
        $this->assertStringContainsString('"jt_empty_object":{}', $body, 'an empty object is still an object');
        $this->assertStringContainsString('"jt_map_emptied":{}', $body, 'a map the filter empties is still a map');
        $this->assertStringNotContainsString('LEAK', $body);
    }
}
