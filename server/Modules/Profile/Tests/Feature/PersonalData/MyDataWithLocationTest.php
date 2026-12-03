<?php

namespace Modules\Profile\Tests\Feature\PersonalData;

use App\Models\User;
use App\Support\UserColumns;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\PersonalData\Services\PresenceLocation;
use RuntimeException;
use Tests\TestCase;

/**
 * The owner opened the Me tab and saw "something went wrong": the app sends its location on every my-data call and the profile wrote it to
 * users.lat / users.long, columns a server with the base and the profile alone does not have (a feature that searches by place adds them), so the whole call
 * answered 400. The location is a side note of the call: on such a server my-data answers 200, and a step that fails never takes the call down.
 */
class MyDataWithLocationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    public function test_my_data_answers_200_when_the_app_sends_its_location(): void
    {
        $me = User::factory()->create();
        Sanctum::actingAs($me);

        $this->getJson('api/my-data?show_counter=true', ['lat' => '30.04', 'long' => '31.23', 'iso' => 'EG'])
            ->assertOk();
    }

    /** the step itself, without the catch of the provider around it: the guard on the two columns is what keeps it from throwing */
    public function test_the_step_does_not_write_coordinates_to_columns_the_server_does_not_have(): void
    {
        if (UserColumns::has('lat') || UserColumns::has('long')) {
            $this->markTestSkipped('this server has users.lat / users.long (a feature that adds them is installed)');
        }
        $me = User::factory()->create();
        $request = Request::create('/api/my-data', 'GET', [], [], [], ['HTTP_LAT' => '30.04', 'HTTP_LONG' => '31.23', 'HTTP_ISO' => 'EG']);

        app(PresenceLocation::class)->apply($me, $request);

        $this->assertTrue(true, 'no exception');
    }

    public function test_the_coordinates_are_kept_when_the_server_has_the_columns(): void
    {
        if (! UserColumns::has('lat') || ! UserColumns::has('long')) {
            $this->markTestSkipped('needs the users.lat and users.long columns (a feature that adds them)');
        }
        $me = User::factory()->create();
        Sanctum::actingAs($me);

        $this->getJson('api/my-data', ['lat' => '30.04', 'long' => '31.23'])->assertOk();

        $this->assertEquals(30.04, (float) User::whereId($me->id)->value('lat'));
    }

    public function test_the_profile_step_that_fails_is_reported_and_does_not_take_my_data_down(): void
    {
        Exceptions::fake();
        $this->app->bind(PresenceLocation::class, fn () => new class extends PresenceLocation {
            public function apply(User $user, Request $request): void
            {
                throw new RuntimeException('boom');
            }
        });
        $me = User::factory()->create();
        Sanctum::actingAs($me);

        $this->getJson('api/my-data?show_counter=true')->assertOk();

        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'boom');
    }
}
