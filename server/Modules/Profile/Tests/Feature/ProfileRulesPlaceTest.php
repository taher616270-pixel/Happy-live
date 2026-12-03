<?php

namespace Modules\Profile\Tests\Feature;

use App\Models\User;
use App\Support\ProfileUpdateParts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * profile.rules: a feature adds its own fields to the app's edit-my-profile request (rules + what to do with them) without the request
 * naming it; with none registered the request is the base's.
 */
class ProfileRulesPlaceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        ProfileUpdateParts::flush();
    }

    protected function tearDown(): void
    {
        ProfileUpdateParts::flush();
        parent::tearDown();
    }

    private function post_as(User $user, array $body)
    {
        Sanctum::actingAs($user);
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        return $this->postJson('api/profile/update', $body);
    }

    public function test_nothing_registered_adds_no_rule(): void
    {
        $this->assertSame([], ProfileUpdateParts::rules(User::factory()->make(), Request::create('/'), ['phone' => []]));
    }

    public function test_a_field_the_base_or_another_owner_judges_is_refused(): void
    {
        $me = User::factory()->make();
        ProfileUpdateParts::register('a', fn () => ['phone' => ['nullable']]);
        try {
            ProfileUpdateParts::rules($me, Request::create('/'), ['phone' => []]);
            $this->fail('the base judges phone');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }

        ProfileUpdateParts::flush();
        ProfileUpdateParts::register('a', fn () => ['handle' => ['nullable']]);
        ProfileUpdateParts::register('b', fn () => ['handle' => ['nullable']]);
        $this->expectException(\LogicException::class);
        ProfileUpdateParts::rules($me, Request::create('/'));
    }

    public function test_a_valid_field_reaches_the_features_save_and_an_invalid_one_does_not(): void
    {
        $user = User::factory()->create();
        $saved = [];
        ProfileUpdateParts::register(
            'handles',
            fn () => ['handle' => ['nullable', 'string', 'max:5']],
            function (User $me, array $validated) use (&$saved) {
                $saved[] = [$me->id, $validated];
            }
        );

        $this->post_as($user, ['name' => 'renamed', 'handle' => 'abc']);
        $this->assertSame([[$user->id, ['handle' => 'abc']]], $saved);
        $this->assertSame('renamed', User::find($user->id)->name, 'the base fields are written as before');

        $saved = [];
        $this->post_as($user, ['name' => 'again', 'handle' => 'far too long']);
        $this->assertSame([], $saved, 'a value the rules refuse is never handed to the feature');
        $this->assertNotSame('again', User::find($user->id)->name, 'the request failed as a whole');

        $this->post_as($user, ['name' => 'third']);
        $this->assertSame([], $saved, 'a request that carried none of its fields does not call it');
        $this->assertSame('third', User::find($user->id)->name);
    }
}
