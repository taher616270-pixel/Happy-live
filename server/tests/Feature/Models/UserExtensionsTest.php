<?php

namespace Tests\Feature\Models;

use App\Models\User;
use App\Support\UserExtensions;
use Tests\TestCase;

/** A feature adds an attribute or a method to User from its provider; the model's own members always win */
final class UserExtensionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UserExtensions::flush(); // a feature provider booted by the app may already hold names (mokalled)
    }

    protected function tearDown(): void
    {
        UserExtensions::flush();
        parent::tearDown();
    }

    private function user(array $attributes = []): User
    {
        $u = new User();
        $u->setRawAttributes($attributes, true);

        return $u;
    }

    public function test_a_registered_attribute_and_method_are_served(): void
    {
        UserExtensions::attribute('jr_score_count', fn (User $u) => (int) $u->getRawOriginal('score_x') + 1, 'jr');
        UserExtensions::method('jrDouble', fn (User $u, int $n = 2) => $n * 2, 'jr');
        $u = $this->user(['score_x' => 41]);

        $this->assertSame(42, $u->jr_score_count);
        $this->assertSame(10, $u->jrDouble(5));
        $this->assertSame(4, $u->jrDouble());
    }

}
