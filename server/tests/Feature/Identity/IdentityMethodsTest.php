<?php

namespace Tests\Feature\Identity;

use App\Support\Identity\IdentityMethod;
use App\Support\Identity\IdentityMethods;
use App\Support\Identity\UserIdIdentity;
use Tests\TestCase;

/**
 * identity.methods: the empty place where the ways a person is named are registered. The base knows users.id only; a registered way
 * shows its value by priority and is asked a search only when the typed value has its shape.
 */
class IdentityMethodsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        IdentityMethods::flush();
    }

    protected function tearDown(): void
    {
        IdentityMethods::flush();
        parent::tearDown();
    }

    private function way(string $key, int $priority, array $values, string $shape = '/^[A-Z]{2}[0-9]+$/'): object
    {
        return new class($key, $priority, $values, $shape) implements IdentityMethod {
            public int $displayCalls = 0;

            public int $resolveCalls = 0;

            public array $displayAsked = [];

            public function __construct(private string $key, private int $priority, private array $values, private string $shape)
            {
            }

            public function key(): string
            {
                return $this->key;
            }

            public function priority(): int
            {
                return $this->priority;
            }

            public function accepts(string $input): bool
            {
                return (bool) preg_match($this->shape, $input);
            }

            public function displayFor(array $userIds): array
            {
                $this->displayCalls++;
                $this->displayAsked[] = $userIds;

                return array_intersect_key($this->values, array_flip($userIds));
            }

            public function resolve(string $value): array
            {
                $this->resolveCalls++;

                return array_keys(array_filter($this->values, fn ($v) => $v === $value));
            }
        };
    }

    public function test_the_base_registers_the_users_id_and_nothing_else(): void
    {
        $this->assertSame(['user_id' => 'base'], IdentityMethods::registered());
        $this->assertSame([5 => '5', 9 => '9'], IdentityMethods::displayFor([5, 9]), 'without a feature the id is what is shown');
        $this->assertSame('5', IdentityMethods::display(5));
        $this->assertSame([5], IdentityMethods::resolve('5'));
        $this->assertSame([], IdentityMethods::resolve('AB12'), 'a value of no known shape names nobody');
        $this->assertSame([], IdentityMethods::resolve(''));
        $this->assertSame([], IdentityMethods::resolve(str_repeat('1', IdentityMethods::MAX_INPUT + 1)));
    }

}
