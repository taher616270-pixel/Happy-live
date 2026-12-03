<?php

namespace Modules\PaymentGateways\Tests\Unit;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\PaymentGateways\Http\Controllers\Concerns\ToastsOnlySafeMessages;
use Tests\TestCase;

/**
 * The money form of the country -> agency sale (and the shipping portal before it) toasted $e->getMessage(): a QueryException carries the SQL and its bindings (review 2026-11-03, P3).
 */
class CountrySaleToastsOnlySafeMessagesTest extends TestCase
{
    private function say(\Throwable $e): string
    {
        $probe = new class {
            use ToastsOnlySafeMessages;

            public function run(\Throwable $e): string
            {
                return $this->safeToastMessage($e);
            }
        };

        return $probe->run($e);
    }

    public function test_a_query_exception_is_never_shown(): void
    {
        $e = new QueryException('mysql', 'insert into shipping_admin_transactions (secret_col) values (?)', ['bind-secret-77'], new \PDOException('SQLSTATE[23000] Duplicate entry'));

        $said = $this->say($e);

        $this->assertStringNotContainsString('shipping_admin_transactions', $said);
        $this->assertStringNotContainsString('bind-secret-77', $said);
        $this->assertSame(__('api_responses.something_went_wrong'), $said);
    }

    public function test_an_unexpected_exception_is_generic(): void
    {
        $this->assertSame(__('api_responses.something_went_wrong'), $this->say(new \LogicException('internal detail Modules\\X\\Secret')));
        $this->assertSame(__('api_responses.something_went_wrong'), $this->say((new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(\App\Models\User::class)));
    }

    public function test_the_wallet_engines_own_refusal_is_shown_as_written(): void
    {
        $this->assertSame('balance not enough', $this->say(new \RuntimeException('balance not enough')));
    }

    public function test_a_validation_message_is_shown(): void
    {
        $v = Validator::make(['amount' => 'x'], ['amount' => 'required|integer']);

        try {
            $v->validate();
            $this->fail('validation passed');
        } catch (ValidationException $e) {
            $this->assertSame($v->errors()->first(), $this->say($e));
        }
    }
}
