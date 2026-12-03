<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Domain\Repositories\UserRepository;
use App\Domain\Services\AuthService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Modules\AdvancedLogin\Services\GoogleAccounts;
use Modules\AdvancedLogin\Services\GoogleLoginMethod;
use Modules\AdvancedLogin\Services\LoginRefusal;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

/**
 * A Google, Apple, Huawei or social sign-in step that fails for a reason nobody threw on purpose is logged for the owner and the person is
 * answered generically. The line says what kind of error it was (the class, the code, and for a database error the SQLSTATE and the
 * driver's error number) and never the exception's message: the message of a database error is the SQL with its values (the email, the
 * provider's id of the person, the device token).
 */
final class RefusalLogHoldsNoValuesTest extends TestCase
{
    use DatabaseTransactions;

    private const VALUES = ['person@example.com', 'google-sub-secret-77', 'device-secret-77'];

    private function logs(): TestHandler
    {
        config(['logging.default' => 'refusal_probe', 'logging.channels.refusal_probe' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        app('log')->forgetChannel('refusal_probe');

        return Log::channel('refusal_probe')->getLogger()->getHandlers()[0];
    }

    private function databaseError(): QueryException
    {
        $driver = new \PDOException('SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry \'person@example.com\' for key \'users_email_unique\'', 23000);
        $driver->errorInfo = ['23000', 1062, 'Duplicate entry \'person@example.com\' for key \'users_email_unique\''];

        return new QueryException('mysql', 'insert into users (email, google_id, device_token) values (?, ?, ?)', self::VALUES, $driver);
    }

    private function assertTheLineSaysTheKindAndHoldsNoValue(TestHandler $handler): void
    {
        $record = $handler->getRecords()[0] ?? null;
        $this->assertNotNull($record, 'the refusal was not logged');
        $this->assertSame(QueryException::class, $record->context['class']);
        $this->assertSame('23000', $record->context['sqlstate']);
        $this->assertSame(1062, $record->context['driver_code']);
        $text = implode("\n", array_map(fn ($r): string => $r->message . ' ' . json_encode($r->context), $handler->getRecords()));
        foreach ([...self::VALUES, 'users_email_unique', 'Duplicate entry'] as $value) {
            $this->assertStringNotContainsString($value, $text, "the log line holds: $value");
        }
    }

    public function test_the_refusal_of_apple_huawei_and_the_social_platforms_logs_the_kind_of_a_database_error_and_none_of_its_values(): void
    {
        $handler = $this->logs();

        $answer = LoginRefusal::message($this->databaseError(), 'loginWithApple failed');

        $this->assertSame(__('api_responses.something_went_wrong'), $answer, 'the person is told nothing of the error');
        $this->assertTheLineSaysTheKindAndHoldsNoValue($handler);
    }

    public function test_the_refusal_of_google_does_the_same(): void
    {
        $handler = $this->logs();
        $method = new \ReflectionMethod(GoogleLoginMethod::class, 'refusalMessage');
        $method->setAccessible(true);

        $answer = $method->invoke(null, $this->databaseError(), 'Google login failed', ['google_id' => 'g-1']);

        $this->assertSame(__('api_responses.something_went_wrong'), $answer);
        $this->assertTheLineSaysTheKindAndHoldsNoValue($handler);
    }

    public function test_a_refusal_made_on_purpose_still_reaches_the_person_and_is_not_logged(): void
    {
        $handler = $this->logs();

        $this->assertSame('you used this email before', LoginRefusal::message(new \Exception('you used this email before'), 'loginWithApple failed'));
        $this->assertSame([], $handler->getRecords());
    }

    public function test_a_failure_of_the_device_history_check_of_a_google_sign_up_logs_the_kind_and_no_value(): void
    {
        $auth = \Mockery::mock(AuthService::class);
        $auth->shouldReceive('guardNewAccountDevice')->once()->andThrow($this->databaseError());
        $accounts = new GoogleAccounts($auth, app(UserRepository::class));
        $handler = $this->logs();

        $thrown = null;
        try {
            $accounts->findOrCreate(['name' => 'Person'], ['sub' => 'g-sub-device-1']);
        } catch (\Exception $e) {
            $thrown = $e;
        }

        $this->assertSame('Something went wrong', $thrown?->getMessage(), 'the sign-up went on, or told the person the error');
        $this->assertTheLineSaysTheKindAndHoldsNoValue($handler);
    }

    public function test_a_failure_to_keep_the_picture_of_a_google_sign_up_logs_the_kind_and_no_value_and_the_account_is_made(): void
    {
        $failure = $this->databaseError();
        \App\Support\FeatureCalls::flush();
        \App\Support\FeatureCalls::register('profile.store_avatar', 'advanced_login', static function () use ($failure): void {
            throw $failure;
        });
        $auth = \Mockery::mock(AuthService::class);
        $auth->shouldReceive('guardNewAccountDevice')->once()->andReturn(null);
        $accounts = new GoogleAccounts($auth, app(UserRepository::class));
        $handler = $this->logs();

        try {
            $user = $accounts->findOrCreate(['name' => 'Person'], ['sub' => 'g-sub-picture-1']);
        } finally {
            \App\Support\FeatureCalls::flush();
        }

        $this->assertSame('g-sub-picture-1', $user->google_id, 'the account was not made');
        $this->assertTrue(collect($handler->getRecords())->contains(fn ($r): bool => $r->message === 'Failed to store user image'), 'the failure was not logged (the picture call never ran)');
        $this->assertTheLineSaysTheKindAndHoldsNoValue($handler);
    }
}
