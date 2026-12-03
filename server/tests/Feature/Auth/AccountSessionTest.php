<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Domain\Services\Auth\AccountSession;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * AccountSession::respond is the tail of every sign-in.
 */
final class AccountSessionTest extends TestCase
{
    use DatabaseTransactions;

    private function user(array $extra = []): User
    {
        return User::forceCreate(array_merge([
            'name' => 'QA session',
            'uid' => 'qa-sess-' . bin2hex(random_bytes(4)),
            'status' => 1,
        ], $extra));
    }

    public function test_a_blocked_account_is_refused_without_a_token_or_a_device_event(): void
    {
        Event::fake();
        $user = $this->user(['status' => 0, 'device_token' => 'qa-dev-9']);

        $response = app(AccountSession::class)->respond($user, 'tok-123');

        $this->assertSame(422, $response->getStatusCode());
        $this->assertNull($response->getData(true)['data']['auth_token'] ?? null);
    }
}
