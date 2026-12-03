<?php

declare(strict_types=1);

namespace Tests\Feature\Errors;

use App\Support\Errors\SafeRefusal;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SafeRefusalTest extends TestCase
{
    public function test_a_plain_exception_gives_its_message(): void
    {
        $this->assertSame('Invalid file upload', SafeRefusal::message(new \Exception('Invalid file upload')));
    }

    public function test_a_validation_exception_gives_its_first_error(): void
    {
        $e = ValidationException::withMessages(['a' => ['first', 'second'], 'b' => 'third']);
        $this->assertSame('first', SafeRefusal::message($e));
    }

    public function test_a_validation_exception_whose_first_field_has_no_messages_gives_the_next_one(): void
    {
        $e = ValidationException::withMessages(['a' => [], 'b' => 'third']);
        $this->assertSame('third', SafeRefusal::message($e));
    }

    public function test_a_subclass_of_exception_gives_null_because_it_can_carry_internals(): void
    {
        $this->assertNull(SafeRefusal::message(new \RuntimeException('SQLSTATE[HY000] secret')));
        $this->assertNull(SafeRefusal::message(new \PDOException('x')));
        $this->assertNull(SafeRefusal::message(new \TypeError('x')));
    }

    public function test_a_validation_exception_without_errors_gives_null(): void
    {
        $this->assertNull(SafeRefusal::message(ValidationException::withMessages([])));
    }
}
