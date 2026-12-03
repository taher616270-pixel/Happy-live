<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The gender (0 female, 1 male) is taken once, by the sign-up call. profile/update afterwards refuses another gender and accepts the same one
 * (an app that still posts it with every save keeps working); only the panel changes it.
 */
class GenderChosenOnceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Support\Identity\FirstInfo::flush();   // an installed Profile registers what it still lacks at boot: the base's test asks for none
        FeatureCalls::flush();   // nothing registered before this test (an installed Profile registers user.gender_locked at boot)
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        parent::tearDown();
    }

    private function raw(User $u): mixed
    {
        return \DB::table('users')->where('id', $u->id)->value('gender');
    }

    public function test_the_sign_up_call_takes_the_gender_including_female(): void
    {
        $me = User::factory()->create(['is_first_login' => 1, 'gender' => 1]);
        Sanctum::actingAs($me);

        $this->postJson('api/profile/update', ['name' => 'Sama', 'gender' => 0, 'birthday' => '1995-05-05'])->assertOk();

        $this->assertSame(0, (int) $this->raw($me));
        $this->assertSame(0, (int) $me->fresh()->is_first_login);
    }

    public function test_a_later_call_naming_another_gender_is_refused_and_changes_nothing(): void
    {
        $me = User::factory()->create(['is_first_login' => 0, 'gender' => 0]);
        Sanctum::actingAs($me);

        $json = $this->postJson('api/profile/update', ['name' => 'Renamed', 'gender' => 1])->json();

        $this->assertNotSame(true, $json['success'] ?? null);
        $this->assertArrayHasKey('gender', (array) ($json['data'] ?? $json['errors'] ?? []));
        $this->assertSame(0, (int) $this->raw($me));
        $this->assertNotSame('Renamed', $me->fresh()->name, 'a refused call writes nothing');
    }

    public function test_a_later_call_naming_the_same_gender_or_none_still_saves_the_name(): void
    {
        $me = User::factory()->create(['is_first_login' => 0, 'gender' => 0]);
        Sanctum::actingAs($me);

        $this->postJson('api/profile/update', ['name' => 'Same', 'gender' => 0])->assertOk();
        $this->assertSame('Same', $me->fresh()->name);
        $this->postJson('api/profile/update', ['name' => 'None'])->assertOk();
        $this->assertSame('None', $me->fresh()->name);
        $this->assertSame(0, (int) $this->raw($me));
    }

    public function test_a_feature_that_says_the_gender_is_not_chosen_lets_a_new_email_account_choose_female(): void
    {
        // an account made by email sign-up: is_first_login 0 and the default gender 1, so the base alone would call "female" a change
        $me = User::factory()->create(['is_first_login' => 0, 'gender' => 1]);
        Sanctum::actingAs($me);
        FeatureCalls::register('user.gender_locked', 'jt_gender', fn (User $u) => false);

        $this->postJson('api/profile/update', ['name' => 'Sama', 'gender' => 0])->assertOk();

        $this->assertSame(0, (int) $this->raw($me));
    }

    public function test_a_feature_that_says_the_gender_is_chosen_refuses_a_change_even_on_a_first_login(): void
    {
        $me = User::factory()->create(['is_first_login' => 1, 'gender' => 1]);
        Sanctum::actingAs($me);
        FeatureCalls::register('user.gender_locked', 'jt_gender', fn (User $u) => true);

        $json = $this->postJson('api/profile/update', ['name' => 'Sama', 'gender' => 0, 'birthday' => '1995-05-05'])->json();

        $this->assertArrayHasKey('gender', (array) ($json['data'] ?? []));
        $this->assertSame(1, (int) $this->raw($me));
    }

    public function test_a_feature_that_answers_null_leaves_the_base_judgement(): void
    {
        $me = User::factory()->create(['is_first_login' => 0, 'gender' => 1]);
        Sanctum::actingAs($me);
        FeatureCalls::register('user.gender_locked', 'jt_gender', fn (User $u) => null);

        $json = $this->postJson('api/profile/update', ['name' => 'Sama', 'gender' => 0])->json();

        $this->assertArrayHasKey('gender', (array) ($json['data'] ?? []));
        $this->assertSame(1, (int) $this->raw($me));
    }
}
