<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Domain\Repositories\UserRepository;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The user search, the user card and the paginated member list loaded a `profile` relation by name. That relation is a feature's: a base
 * installed alone has none and those three answered RelationNotFoundException. The picture is asked by key now (UserPayload 'avatar'),
 * so the lists work whether or not the feature that answers it is installed.
 */
final class UserRepositoryListsDoNotAskForAFeatureRelationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_search_the_card_and_the_paginated_list_answer_for_real_users(): void
    {
        $users = User::factory()->count(2)->create();
        $ids = $users->pluck('id')->all();
        $repository = app(UserRepository::class);

        $this->assertEqualsCanonicalizing($ids, $repository->getUsers($ids)->pluck('id')->all());
        $this->assertEqualsCanonicalizing($ids, $repository->getUsersWithPaginate($ids, 10)->pluck('id')->all());
        // the number he is found by: his ID, or the UID column when the add-on is on (written here, from the users table itself)
        $found = $users[0];
        if (\App\Support\Identity\UserNumber::hasUid()) {
            $number = (string) random_int(700000000, 799999999);
            \Illuminate\Support\Facades\DB::table('users')->where('id', $found->id)->update(['uid' => $number]);
        } else {
            $number = (string) $found->id;
        }

        $result = $repository->filterUserNew($number);

        $this->assertSame($found->id, $result->first()->id);
        $this->assertNotContains($users[1]->id, $result->pluck('id')->all());
    }
}
