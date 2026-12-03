<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Contracts\Auth\LoginMethod;
use App\Models\User;
use App\Services\Auth\EmailPasswordLogin;
use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The base signs a user in by email + password (it had only the phone path: type=email_pass fell through to
 * "invalid login method"), through the same registry and the same AccountSession every other method uses.
 */
final class EmailPasswordLoginTest extends TestCase
{
    use DatabaseTransactions;

    private function user(array $extra = []): User
    {
        return User::forceCreate(array_merge([
            'name' => 'QA email',
            'uid' => 'qa-mail-' . bin2hex(random_bytes(4)),
            'email' => 'qa.' . bin2hex(random_bytes(4)) . '@example.test',
            'password' => 'Correct-Horse-1',   // the model hashes it
            'status' => 1,
        ], $extra));
    }

    private function login(string $email, string $password): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['X-Device-Token' => 'qa-device-mail'])->postJson('/api/auth/login', [
            'type' => 'email_pass', 'email' => $email, 'password' => $password, 'device_token' => 'qa-device-mail',
        ]);
    }

    public function test_the_right_email_and_password_get_a_working_session(): void
    {
        $user = $this->user();

        $response = $this->login($user->email, 'Correct-Horse-1');

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $response->assertJsonPath('data.id', $user->id);
        $this->assertNotSame('', (string) $response->json('data.auth_token'));
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_a_wrong_password_and_an_unknown_email_get_the_same_refusal(): void
    {
        $user = $this->user();

        $wrong = $this->login($user->email, 'not-the-password');
        $unknown = $this->login('nobody.' . bin2hex(random_bytes(3)) . '@example.test', 'Correct-Horse-1');

        $this->assertSame(422, $wrong->getStatusCode());
        $this->assertSame(422, $unknown->getStatusCode());
        $this->assertSame($wrong->json('message'), $unknown->json('message'), 'the reply does not say which emails exist');
        $this->assertSame(0, $user->tokens()->count());
    }
}
