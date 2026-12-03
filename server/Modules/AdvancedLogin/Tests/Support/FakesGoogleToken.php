<?php

namespace Modules\AdvancedLogin\Tests\Support;

use App\Domain\Repositories\UserRepository;
use App\Support\Auth\AuthMethodRegistry;
use Modules\AdvancedLogin\Services\GoogleAccounts;
use Modules\AdvancedLogin\Services\GoogleIdToken;
use Modules\AdvancedLogin\Services\GoogleLoginMethod;

/**
 * The Google add-on's only call to Google is GoogleIdToken::verify(). This puts canned claims behind it (false = Google refuses the
 * token) and leaves every other line the real production code path: the audience guard, the id comparison, find-or-create, the
 * session, bind and recall.
 */
trait FakesGoogleToken
{
    /** @param array<string, mixed>|false ...$answers what Google answers, one per call (the last one repeats) */
    protected function fakeGoogleToken(array|false ...$answers): void
    {
        $token = new class($answers) extends GoogleIdToken {
            public function __construct(private array $answers)
            {
            }

            public function verify(?string $idToken): array|false
            {
                return count($this->answers) > 1 ? array_shift($this->answers) : $this->answers[0];
            }
        };

        $this->app->make(AuthMethodRegistry::class)->register(
            new GoogleLoginMethod(
                $this->app->make(GoogleAccounts::class),
                $token,
                $this->app->make(UserRepository::class)
            )
        );
    }
}
