<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every route that takes an email before sign-in stops at the length: an email over 255 characters is refused by `max` and the
 * address form is never checked (`bail`). The form check is the costly rule, so it runs only on a value of a normal length.
 *
 * The validator here counts the form checks it is asked for; an ordinary invalid email on the same route shows the count works there.
 */
final class OverlongEmailStopsAtItsLengthTest extends TestCase
{
    /** @var list<string> the values the form check was asked about */
    public static array $formChecks = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        self::$formChecks = [];
        $this->app['validator']->resolver(static fn ($translator, $data, $rules, $messages, $attributes) => new class ($translator, $data, $rules, $messages, $attributes) extends Validator {
            public function validateEmail($attribute, $value, $parameters)
            {
                OverlongEmailStopsAtItsLengthTest::$formChecks[] = is_string($value) ? $value : '';

                return parent::validateEmail($attribute, $value, $parameters);
            }
        });
    }

    /** @return array<string,array{0:string,1:array<string,string>}> the route and the other fields it is posted with */
    public static function routes(): array
    {
        return [
            'email sign-up' => ['/api/auth/email/register', ['password' => 'a-long-password-1']],
            'email sign-up code' => ['/api/auth/email/verify', ['code' => '123456']],
            'forgotten password' => ['/api/auth/email/forgot', []],
            'password reset' => ['/api/auth/email/reset', ['code' => '123456', 'password' => 'a-long-password-1']],
            'restore a deleted account' => ['/api/auth/restore-account', ['password' => 'a-long-password-1']],
            'sign-in by email' => ['/api/auth/login', ['type' => 'email_pass', 'password' => 'a-long-password-1']],
            'sign-up by email' => ['/api/auth/register', ['type' => 'email_pass', 'password' => 'a-long-password-1']],
        ];
    }

    private function postEmail(string $route, array $fields, string $email): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['X-Device-Token' => 'qa-overlong-email'])->postJson($route, $fields + ['email' => $email]);
    }

    #[DataProvider('routes')]
    public function test_an_overlong_email_is_refused_without_its_form_being_checked(string $route, array $fields): void
    {
        $overlong = str_repeat('ä', 300) . '@example.test';

        $response = $this->postEmail($route, $fields, $overlong);

        $this->assertContains($response->getStatusCode(), [400, 422], $route . ' answered ' . $response->getStatusCode() . ': ' . $response->getContent());
        $this->assertSame([], self::$formChecks, $route . ' checked the form of an email over 255 characters');
    }

    #[DataProvider('routes')]
    public function test_an_email_of_a_normal_length_still_has_its_form_checked(string $route, array $fields): void
    {
        $response = $this->postEmail($route, $fields, 'not-an-email');

        $this->assertContains($response->getStatusCode(), [400, 422], $route . ' answered ' . $response->getStatusCode() . ': ' . $response->getContent());
        $this->assertSame(['not-an-email'], self::$formChecks, $route . ' did not check the form of the email');
    }
}
