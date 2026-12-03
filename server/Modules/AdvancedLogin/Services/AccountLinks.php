<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Services;

use App\Models\User;
use App\Support\Auth\AuthMethodRegistry;
use Modules\AdvancedLogin\Contracts\LinksIdentity;
use Modules\AdvancedLogin\Support\LinkHint;

/**
 * What the account-links screen shows about ONE signed-in person: how the account signs in (email, number), every other sign-in the server
 * offers right now and whether this account already holds it, and whether the password can be changed (only an account that holds an
 * email or a number can: the code goes there). Built from the registry, so a method that is off or not installed is not in the answer.
 */
final class AccountLinks
{
    /** the private relay address Apple hands out: mail to it does not reach the person, so it does not count as an email of the account */
    private const RELAY_DOMAIN = '@privaterelay.appleid.com';

    public function __construct(private readonly AuthMethodRegistry $registry)
    {
    }

    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $methods = [];
        foreach ($this->registry->available() as $method) {
            if (! $method instanceof LinksIdentity) {
                continue;
            }
            $state = $method->linkState($user);
            $methods[] = ['type' => $method->type(), 'bound' => $state['bound'], 'hint' => $state['hint']];
        }

        $email = $this->email($user);
        $byEmail = $email !== null && $this->emailRecoveryOpen();
        $phone = collect($methods)->firstWhere('type', 'phone_pass');
        $byPhone = $phone !== null && $phone['bound'] === true;
        // a number linked to an account that holds a password keeps that password (the app asks for one only when there is none)
        $passwordSet = is_string($user->password) && $user->password !== '';

        return [
            'email' => ['bound' => $email !== null, 'hint' => LinkHint::email($email)],
            'methods' => $methods,
            'password' => ['set' => $passwordSet, 'by_email' => $byEmail, 'by_phone' => $byPhone, 'can_change' => $byEmail || $byPhone],
        ];
    }

    private function email(User $user): ?string
    {
        $email = trim((string) $user->email);

        return $email === '' || str_ends_with(mb_strtolower($email), self::RELAY_DOMAIN) ? null : $email;
    }

    private function emailRecoveryOpen(): bool
    {
        $method = $this->registry->find('email_pass');

        return $method !== null && ($method->clientConfig()['emailRecoveryEnabled'] ?? false) === true;
    }
}
