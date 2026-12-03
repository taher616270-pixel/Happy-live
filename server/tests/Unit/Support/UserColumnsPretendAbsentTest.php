<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\UserColumns;
use Tests\TestCase;

/** The seam that lets a test build "this server has no such users column" without dropping anything. */
final class UserColumnsPretendAbsentTest extends TestCase
{
    public function test_a_pretended_column_looks_absent_in_has_and_existing_and_the_others_stay(): void
    {
        $this->assertTrue(UserColumns::has('email'), 'users.email is a base column');

        UserColumns::pretendAbsent(['email']);

        $this->assertFalse(UserColumns::has('email'));
        $this->assertSame(['name'], UserColumns::existing(['email', 'name']));
        $this->assertTrue(UserColumns::has('name'), 'a column that is not pretended away answers as the table says');
    }

    public function test_without_the_seam_the_column_looks_present_and_the_next_test_gets_it_back(): void
    {
        $this->assertTrue(UserColumns::has('email'));
        $this->assertSame(['email', 'name'], UserColumns::existing(['email', 'name']));

        UserColumns::pretendAbsent(['email']);
        UserColumns::forgetPretending();

        $this->assertTrue(UserColumns::has('email'), 'what tearDown calls hands the real answer back');
    }

    public function test_the_seam_refuses_to_run_outside_the_tests(): void
    {
        $this->app['env'] = 'production';

        try {
            UserColumns::pretendAbsent(['email']);
            $this->fail('the seam ran in production');
        } catch (\LogicException) {
            $this->assertTrue(UserColumns::has('email'));
        }
    }
}
