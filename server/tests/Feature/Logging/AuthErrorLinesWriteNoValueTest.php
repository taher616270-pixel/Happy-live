<?php

declare(strict_types=1);

namespace Tests\Feature\Logging;

use App\Http\Controllers\Api\V1\EmailAuthController;
use App\Domain\Services\AuthService;
use App\Services\Auth\EmailCodes;
use App\Services\Auth\PanelPasswordReset;
use App\Services\Mail\RuntimeMailer;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\Concerns\ReadsTheLogOfAClient;
use Tests\TestCase;

/**
 * The two lines of the base that sit nearest to the most private values: the account a person is making (its email is in the insert that failed) and the
 * link that lets a panel account choose a new password. LOG_LEVEL=error is every client's level, so what these lines write is written, read by the
 * operators and shipped to third parties: the message of a QueryException is the SQL with the bound values put in, so they write its class and code.
 */
final class AuthErrorLinesWriteNoValueTest extends TestCase
{
    use DatabaseTransactions;
    use ReadsTheLogOfAClient;

    private const EMAIL = 'new.person.77@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->theLogOfAClient('error');
    }

    private function theInsertThatFailed(): QueryException
    {
        return new QueryException(
            'mysql',
            'insert into `users` (`email`, `password`) values (?, ?)',
            [self::EMAIL, 'hash'],
            new \PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . self::EMAIL . "' for key 'users_email_unique'", 23000)
        );
    }

    private function assertTheLineHoldsNoValue(string $line): void
    {
        $this->assertStringContainsString('"error":' . json_encode(QueryException::class), $line);
        $this->assertStringContainsString('"code":', $line);
        $this->assertStringNotContainsString(self::EMAIL, $line);
        $this->assertStringNotContainsString('SQLSTATE', $line);
        $this->assertStringNotContainsString('insert into', $line);
    }

    public function test_an_account_that_could_not_be_made_is_written_without_its_email(): void
    {
        $auth = Mockery::mock(AuthService::class);
        $auth->shouldReceive('registerByEmail')->andThrow($this->theInsertThatFailed());
        $this->app->instance(AuthService::class, $auth);
        $controller = $this->app->make(EmailAuthController::class);

        $reply = (new \ReflectionMethod($controller, 'createAndRespond'))->invoke($controller, self::EMAIL, 'hash', null);

        $this->assertSame(422, $reply->getStatusCode(), 'the person is told it did not work');
        $this->assertStringNotContainsString(self::EMAIL, (string) $reply->getContent());
        $this->assertTheLineHoldsNoValue($this->assertTheClientLogHasOneErrorLine('registerByEmail failed'));
    }

    public function test_a_reset_link_that_could_not_be_issued_is_written_without_the_account(): void
    {
        $email = 'reset-' . uniqid() . '@example.test';
        DB::table('admin_users')->insert(['email' => $email, 'password' => Hash::make('old-password-1'), 'name' => 'QA Reset', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $codes = Mockery::mock(EmailCodes::class);
        $codes->shouldReceive('issueLink')->andThrow(new QueryException(
            'mysql',
            'insert into `email_codes` (`email`) values (?)',
            [$email],
            new \PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . $email . "'", 23000)
        ));
        $mailer = Mockery::mock(RuntimeMailer::class);
        $mailer->shouldReceive('deliverable')->andReturn(true);

        (new PanelPasswordReset($codes, $mailer))->request($email, 'admin', '10.77.1.1');

        $line = $this->assertTheClientLogHasOneErrorLine('panel password reset link not issued');
        $this->assertStringContainsString('"error":' . json_encode(QueryException::class), $line);
        $this->assertStringNotContainsString($email, $line);
        $this->assertStringNotContainsString('SQLSTATE', $line);
    }
}
