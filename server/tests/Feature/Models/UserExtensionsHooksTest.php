<?php

namespace Tests\Feature\Models;

use App\Models\User;
use App\Support\UserExtensions;
use Tests\TestCase;

/**
 * wave5 98: the two hooks a feature needs when the model wins and a plain extension cannot reach it.
 *  - decorate(): the base computes a value (public_id = the uid) and asks `decorated`; a feature that owns a better one
 *    (a special id) answers it. With no decorator the base's own value stands.
 *  - scope(): `User::searchByUid(...)` and `$query->searchByUid(...)` come from the feature that owns the search; another
 *    model asking for a scope of the same name is untouched.
 */
class UserExtensionsHooksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UserExtensions::flush();
    }

    protected function tearDown(): void
    {
        UserExtensions::flush();
        parent::tearDown();
    }

    public function test_a_decorator_gets_the_base_value_and_decides_the_final_one(): void
    {
        UserExtensions::decorate('public_id', fn (User $u, $base) => $base === 'abc' ? '777' : $base, 'store');

        $this->assertSame('777', UserExtensions::decorated(new User(), 'public_id', 'abc'));
        $this->assertSame('xyz', UserExtensions::decorated(new User(), 'public_id', 'xyz'), 'it can leave the base value alone');
        $this->assertSame('store', UserExtensions::registered()['decorators']['public_id']);
    }

}
