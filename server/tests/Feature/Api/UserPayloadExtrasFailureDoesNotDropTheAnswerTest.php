<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/** A feature's addition to a screen's answer that throws is reported and its keys are left out: my-data still answers 200 with the others. */
final class UserPayloadExtrasFailureDoesNotDropTheAnswerTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    public function test_a_throwing_extension_is_reported_and_the_answer_goes_on_without_its_keys(): void
    {
        Exceptions::fake();
        UserPayload::extend('my_data', 'jt_broken', function () {
            throw new \RuntimeException('feature column is gone');
        });
        UserPayload::extend('my_data', 'jt_fine', fn () => ['jt_fine_key' => 'ok']);
        $user = $this->appUser();

        $res = $this->withHeaders(['Authorization' => 'Bearer ' . $user->createToken('api_token')->plainTextToken])->getJson('/api/my-data');

        $res->assertOk()->assertJsonPath('data.jt_fine_key', 'ok');
        $this->assertArrayNotHasKey('jt_broken_key', $res->json('data'));
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'feature column is gone');
    }
}