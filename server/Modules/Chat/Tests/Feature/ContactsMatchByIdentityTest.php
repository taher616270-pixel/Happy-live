<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use App\Support\Identity\IdentityMethods;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContactsMatchByIdentityTest extends TestCase
{
    use \Modules\Chat\Tests\Support\OpensChatSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireColumn('users', 'phone');
    }
    use DatabaseTransactions;

    private function match(User $caller, array $phones)
    {
        Sanctum::actingAs($caller);
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        return $this->postJson('/api/contacts/match', ['phones' => $phones]);
    }

    public function test_a_number_is_matched_by_its_last_ten_digits_and_the_caller_is_left_out(): void
    {
        $caller = User::factory()->create(['phone' => '+201012345670']);
        $friend = User::factory()->create(['phone' => '+201099990001']);
        User::factory()->create(['phone' => '+201099990002']);

        $answer = $this->match($caller, ['01099990001', '+20 10 1234 5670', '123'])->assertOk()->json('data');

        $this->assertCount(1, $answer, 'only the friend: the caller is never his own contact and a short number matches nobody');
        $this->assertSame($friend->id, $answer[0]['id']);
        $this->assertSame('1099990001', $answer[0]['phone_key']);
    }

    public function test_without_a_way_that_knows_numbers_nobody_is_shown(): void
    {
        $caller = User::factory()->create();
        User::factory()->create(['phone' => '+201099990003']);
        IdentityMethods::flush();

        $this->assertSame([], $this->match($caller, ['01099990003'])->assertOk()->json('data'));
    }
}
