<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use App\Support\FeatureSwitch;
use App\Support\Identity\FirstInfo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The details a person gives on the way in belong to the features (the profile), the base asks for nothing: with none registered nobody is
 * held. my-data says `needs_info` (with `missing_info`, the names) while the first-login flag is up and a feature says something is missing.
 */
final class FirstInfoIsRequiredTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        FirstInfo::flush();
    }

    protected function tearDown(): void
    {
        FirstInfo::flush();
        FeatureSwitch::useManifests(null);
        parent::tearDown();
    }

    private function myData(User $user): array
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $user->createToken('api_token')->plainTextToken])->getJson('/api/my-data')->assertOk()->json('data');
    }

    public function test_with_no_feature_nobody_is_held_even_without_a_name(): void
    {
        $user = $this->appUser(['name' => '', 'is_first_login' => 1]);

        $data = $this->myData($user);

        $this->assertFalse($data['needs_info']);
        $this->assertSame([], $data['missing_info']);
        $this->assertFalse($data['is_first']);
    }

    public function test_a_feature_that_says_a_field_is_missing_makes_it_needs_info(): void
    {
        FirstInfo::register('jt_fields', fn (User $u) => ['x']);
        $user = $this->appUser(['name' => 'Sama', 'is_first_login' => 1]);

        $data = $this->myData($user);

        $this->assertTrue($data['needs_info']);
        $this->assertSame(['x'], $data['missing_info']);
        $this->assertTrue($data['is_first']);
    }

    public function test_everything_given_is_not_needs_info(): void
    {
        FirstInfo::register('jt_fields', fn (User $u) => []);
        $user = $this->appUser(['name' => 'Sama', 'is_first_login' => 1]);

        $data = $this->myData($user);

        $this->assertFalse($data['needs_info']);
        $this->assertSame([], $data['missing_info']);
    }

    public function test_a_user_past_the_first_entry_is_held_while_something_is_missing(): void
    {
        FirstInfo::register('jt_fields', fn (User $u) => ['birthday']);
        $user = $this->appUser(['name' => 'Sama', 'is_first_login' => 0]);

        $data = $this->myData($user);

        $this->assertTrue($data['needs_info']);
        $this->assertSame(['birthday'], $data['missing_info']);
    }

    public function test_a_user_past_the_first_entry_with_everything_given_is_not_held(): void
    {
        FirstInfo::register('jt_fields', fn (User $u) => []);
        $user = $this->appUser(['name' => 'Sama', 'is_first_login' => 0]);

        $data = $this->myData($user);

        $this->assertFalse($data['needs_info']);
        $this->assertSame([], $data['missing_info']);
    }

    public function test_a_user_past_the_first_entry_is_let_go_once_the_missing_is_given_no_loop(): void
    {
        $missing = ['birthday'];
        FirstInfo::register('jt_fields', function (User $u) use (&$missing) {
            return $missing;
        });
        $user = $this->appUser(['name' => 'Sama', 'is_first_login' => 0]);
        $headers = ['Authorization' => 'Bearer ' . $user->createToken('api_token')->plainTextToken];
        $this->assertTrue($this->withHeaders($headers)->getJson('/api/my-data')->assertOk()->json('data.needs_info'));

        $missing = [];
        $this->assertFalse($this->withHeaders($headers)->getJson('/api/my-data')->assertOk()->json('data.needs_info'));
    }

    public function test_the_profile_call_keeps_the_flag_up_while_something_is_missing_and_brings_it_down_when_nothing_is(): void
    {
        $missing = ['x'];
        FirstInfo::register('jt_fields', function (User $u) use (&$missing) {
            return $missing;
        });
        $me = $this->appUser(['name' => '', 'is_first_login' => 1]);
        Sanctum::actingAs($me);

        $this->postJson('api/profile/update', ['name' => 'Sama', 'birthday' => '1995-05-05'])->assertOk();
        $this->assertSame(1, (int) $me->fresh()->is_first_login, 'a feature field is still missing: the flag stays');

        $missing = [];
        $this->postJson('api/profile/update', ['name' => 'Sama', 'birthday' => '1995-05-05'])->assertOk();
        $this->assertSame(0, (int) $me->fresh()->is_first_login, 'nothing missing: the flag comes down');
    }

    public function test_two_features_answers_are_joined_and_a_throwing_one_is_reported_and_left_out_of_the_display(): void
    {
        Exceptions::fake();
        FirstInfo::register('jt_one', fn (User $u) => ['birthday', 'x']);
        FirstInfo::register('jt_broken', function (User $u) {
            throw new \RuntimeException('feature broke');
        });
        FirstInfo::register('jt_two', fn (User $u) => ['phone', 'x']);
        $user = $this->appUser(['name' => 'Sama', 'is_first_login' => 1]);

        $data = $this->myData($user);

        $this->assertTrue($data['needs_info']);
        $this->assertSame(['birthday', 'x', 'phone'], $data['missing_info'], 'both features, the shared name once');
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'feature broke');
    }

    public function test_a_feature_that_throws_when_the_flag_is_lowered_keeps_it_up(): void
    {
        Exceptions::fake();
        FirstInfo::register('jt_broken', function (User $u) {
            throw new \RuntimeException('feature broke');
        });
        $me = $this->appUser(['name' => 'Sama', 'is_first_login' => 1]);
        Sanctum::actingAs($me);

        $this->postJson('api/profile/update', ['name' => 'Sama', 'birthday' => '1995-05-05'])->assertOk();
        $this->assertSame(1, (int) $me->fresh()->is_first_login, 'a feature that could not say: the flag stays up (profile call)');

        app(\App\Domain\Repositories\UserRepository::class)->updateIsLogout($me->fresh(), false);
        $this->assertSame(1, (int) $me->fresh()->is_first_login, 'and at sign-in');
    }

    public function test_a_closed_feature_is_not_asked(): void
    {
        FeatureSwitch::useManifests(fn () => ['jt_closed' => ['slug' => 'jt_closed', 'module' => 'JtClosed', 'app_switch' => 'jt_closed']]);
        DB::table('app_features')->updateOrInsert(['slug' => 'jt_closed'], ['name' => 'jt_closed', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\AppFeatureService::forgetStatus('jt_closed');
        $asked = false;
        FirstInfo::register('jt_closed', function (User $u) use (&$asked) {
            $asked = true;

            return ['y'];
        });
        $user = $this->appUser(['name' => 'Sama', 'is_first_login' => 1]);

        $data = $this->myData($user);

        $this->assertFalse($asked, 'a closed feature is never asked');
        $this->assertSame([], $data['missing_info']);
    }
}
