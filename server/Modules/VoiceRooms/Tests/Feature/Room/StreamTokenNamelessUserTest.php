<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * users.name is nullable and users.uid is NOT a uid string — UserObserver
 * draws it as a random 7-digit integer (migration 2023_01_26_121912 types the
 * column unsignedBigInteger). So `$user->name ?? $user->uid ?? $identity`
 * handed the engine a bare number for any user without a name, and the kit
 * painted that number as the display name in every room they entered.
 *
 * The engine team's own policy, confirmed in writing on #193: a missing name is
 * sent as null on BOTH user_name and name, never the identity — the kit draws
 * an icon where the name would be. UtdStreamTrait::generateStreamToken already
 * drops a falsy name from the payload, so removing the fallbacks is all it
 * takes to match.
 */
class StreamTokenNamelessUserTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Queue::fake();

        \Modules\VoiceRooms\Services\StreamSettings::set('app_id', 'qa-app');
        \Modules\VoiceRooms\Services\StreamSettings::set('server_secret', 'qa-secret');
        \Modules\VoiceRooms\Services\StreamSettings::set('base_url', 'https://engine.qa.invalid/api/v1');
        Cache::flush();

        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        $this->user = User::factory()->create();
    }

    /**
     * Sanctum holds the instance it was given, and the controller reads the
     * name off that same object — so the state under test has to be set on the
     * model the request will actually see, not written round it with a query.
     */
    private function actingAsUserWith(array $attributes): void
    {
        DB::table('users')->where('id', $this->user->id)->update($attributes);
        Sanctum::actingAs($this->user->fresh());
    }

    /** The payload the engine actually received for this caller. */
    private function mintedBody(): array
    {
        $this->postJson('api/stream/token', [
            'room_name' => 'qa-name-' . uniqid(),
            'service'   => 'rooms',
        ])->assertOk();

        $sent = [];
        Http::assertSent(function ($request) use (&$sent) {
            if (!str_ends_with($request->url(), '/token')) {
                return false;
            }
            $sent = $request->data();

            return true;
        });

        return $sent;
    }

    public function test_a_user_without_a_name_sends_no_name_at_all(): void
    {
        $this->requireFeatures('Profile');
        $this->actingAsUserWith(['name' => null]);
        $uid = (string) DB::table('users')->where('id', $this->user->id)->value('uid');

        $this->assertNotSame('', $uid, 'precondition: the observer allocated a uid');
        $this->assertMatchesRegularExpression('/^\d+$/', $uid, 'precondition: uid is a bare number, not a uid string');

        $body = $this->mintedBody();

        $this->assertArrayNotHasKey(
            'name',
            $body,
            'A nameless user must reach the engine with no name at all. It received: '
            . var_export($body['name'] ?? null, true)
        );
    }

    /**
     * A user with no name and no uid: User's uid accessor answers the account id (a bare number again), so the number is there for a reader to
     * paint as a name. It is asserted that it is not sent, because the guarantee is about what the engine receives, not about which leg of a chain
     * produced it.
     */
    public function test_a_user_with_neither_a_name_nor_a_uid_sends_no_name(): void
    {
        $this->requireFeatures('Profile');
        $this->actingAsUserWith(['name' => null, 'uid' => null]);

        // User::getUidAttribute shows the account's id when it has no uid (the public-number add-on's column is empty): a bare number, as ever, and still never the name
        $this->assertSame((string) $this->user->id, (string) $this->user->fresh()->uid, 'precondition: a null uid reads as the account id');
        $this->assertArrayNotHasKey('name', $this->mintedBody(), 'the numeric identity was sent as the display name');
    }

    /** Removing the fallbacks must not stop a real name from being sent. */
    public function test_a_real_name_is_still_sent(): void
    {
        $this->actingAsUserWith(['name' => 'Qa Display Name']);

        $this->assertSame('Qa Display Name', $this->mintedBody()['name'] ?? null);
    }
}
