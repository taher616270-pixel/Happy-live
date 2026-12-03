<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Support\PresenceUpdates;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * One feature's presence step that throws must not take the "me" tab down for everybody: my-data still answers 200, the failure is
 * reported (the log), and the steps after it still run. What the base does itself (device token, online time, the payload) still
 * fails loudly.
 */
final class PresenceStepFailureDoesNotDropMyDataTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        PresenceUpdates::flush();
    }

    protected function tearDown(): void
    {
        PresenceUpdates::flush();
        parent::tearDown();
    }

    private function myData($user)
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $user->createToken('api_token')->plainTextToken])->getJson('/api/my-data');
    }

    public function test_a_throwing_feature_step_is_reported_and_the_rest_of_the_ping_goes_on(): void
    {
        Exceptions::fake();
        $ran = [];
        PresenceUpdates::register('jt_broken', function () {
            throw new \RuntimeException('lat/long column is gone');
        });
        PresenceUpdates::register('jt_after', function () use (&$ran) {
            $ran[] = 'after';
        });

        $this->myData($this->appUser())->assertOk();

        $this->assertSame(['after'], $ran, 'the step after the broken one still ran');
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'lat/long column is gone');
    }

    public function test_a_failure_of_the_base_itself_still_fails_the_call(): void
    {
        $user = $this->appUser();
        $this->partialMock(\App\Domain\Repositories\UserRepository::class, function ($m) {
            $m->shouldReceive('updateDeviceToken')->andThrow(new \RuntimeException('base broke'));
        });

        $this->myData($user)->assertStatus(400);
    }
}
