<?php

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use App\Support\UserPayload;
use Tests\TestCase;

/**
 * `level_badges` is a preload-only key: a users query that asks for it loads the two ladders' steps with the list, so drawing the badges of a page of
 * users costs no query per user.
 */
class LevelBadgesPreloadKeyTest extends TestCase
{
    public function test_the_key_is_there_and_adds_both_ladders_to_a_users_query(): void
    {
        $this->assertTrue(UserPayload::has('level_badges'));

        $query = UserPayload::preload(User::query(), 'level_badges');

        $this->assertEqualsCanonicalizing(['receiverLevel', 'senderLevel'], array_keys($query->getEagerLoads()));
    }

    public function test_a_key_nobody_registered_adds_nothing(): void
    {
        $this->assertSame([], UserPayload::preload(User::query(), 'no_such_preload_key')->getEagerLoads());
    }
}
