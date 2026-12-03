<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\User;
use Modules\Profile\Support\ProfileFields;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * PF-1 (sig/I2 + v2): a feature fills `extensions.<slug>` = {v, fields} of the profile; one batch call per feature,
 * visibility per field (public / self / admin), a switched-off feature is absent, an undeclared field is dropped.
 */
final class ProfileFieldsTest extends TestCase
{
    use DatabaseTransactions;

    private const SLUGS = ['pf_chat', 'pf_wallet', 'pf_off'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        foreach (self::SLUGS as $s) {
            ProfileFields::forget($s);
        }
    }

    protected function tearDown(): void
    {
        foreach (self::SLUGS as $s) {
            ProfileFields::forget($s);
        }
        parent::tearDown();
    }

    private function user(): User
    {
        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
    }

    public function test_each_feature_answers_once_for_all_users_and_visibility_follows_the_viewer(): void
    {
        [$a, $b] = [$this->user(), $this->user()];
        $calls = 0;
        ProfileFields::register('pf_chat', 2, ['online' => 'public', 'show_chat' => 'self', 'flags' => 'admin'],
            function (Collection $users) use (&$calls) {
                $calls++;

                return $users->mapWithKeys(fn (User $u) => [$u->id => ['online' => true, 'show_chat' => false, 'flags' => 'x', 'secret' => 'never']])->all();
            });

        $out = ProfileFields::forUsers([$a, $b], $a->id);

        $this->assertSame(1, $calls, 'one batch call per feature, not one per user');
        $this->assertSame(['v' => 2, 'online' => true, 'show_chat' => false], $out[$a->id]['pf_chat'], 'self sees public + self');
        $this->assertSame(['v' => 2, 'online' => true], $out[$b->id]['pf_chat'], 'someone else sees public only');
        $this->assertSame(['v' => 2, 'online' => true, 'show_chat' => false, 'flags' => 'x'], ProfileFields::forUsers([$a], null, true)[$a->id]['pf_chat'], 'admin sees all declared');
        $this->assertArrayNotHasKey('secret', $out[$a->id]['pf_chat'], 'an undeclared field is dropped');
    }

    public function test_a_switched_off_feature_and_a_user_it_says_nothing_about_are_absent(): void
    {
        $a = $this->user();
        DB::table('app_features')->updateOrInsert(['slug' => 'pf_off'], ['name' => 'pf_off', 'status' => 0, 'updated_at' => now()]);
        ProfileFields::register('pf_off', 1, ['x' => 'public'], fn (Collection $u) => $u->mapWithKeys(fn ($x) => [$x->id => ['x' => 1]])->all());
        ProfileFields::register('pf_wallet', 1, ['coins' => 'self'], fn () => []);

        $this->assertSame([], ProfileFields::forUsers([$a], $a->id));
        $this->assertSame('{}', json_encode(ProfileFields::forUser($a, $a->id)));
    }

    public function test_bad_registrations_are_refused(): void
    {
        foreach ([
            fn () => ProfileFields::register('Bad', 1, [], fn () => []),
            fn () => ProfileFields::register('pf_chat', 0, [], fn () => []),
            fn () => ProfileFields::register('pf_chat', 1, ['v' => 'public'], fn () => []),
            fn () => ProfileFields::register('pf_chat', 1, ['x' => 'everyone'], fn () => []),
        ] as $i => $bad) {
            try {
                $bad();
                $this->fail("registration {$i} must be refused");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        ProfileFields::register('pf_chat', 1, ['a' => 'public'], fn () => []);
        ProfileFields::register('pf_chat', 1, ['a' => 'public'], fn () => []); // the same declaration again: a re-boot, fine
        $this->expectException(\LogicException::class);
        ProfileFields::register('pf_chat', 2, ['a' => 'public'], fn () => []); // a different one under the same slug
    }

    /** Omar's review: no user nobody asked for, no empty {v} for a user with nothing visible, a failing feature alone */
    public function test_the_output_holds_only_the_asked_users_with_something_visible_and_survives_a_failing_feature(): void
    {
        [$a, $b, $stranger] = [$this->user(), $this->user(), $this->user()];
        ProfileFields::register('pf_chat', 1, ['online' => 'public', 'show_chat' => 'self'],
            fn (Collection $users) => [$a->id => ['online' => true], $b->id => ['show_chat' => true], $stranger->id => ['online' => true]]);
        ProfileFields::register('pf_off', 1, ['x' => 'public'], fn () => throw new \RuntimeException('feature down'));

        $out = ProfileFields::forUsers([$a, $b], $a->id);

        $this->assertSame([$a->id], array_keys($out), 'b has only a self field seen by a, the stranger was never asked for');
        $this->assertSame(['pf_chat' => ['v' => 1, 'online' => true]], $out[$a->id], 'the failing feature is just absent');
    }

    public function test_the_profile_response_carries_extensions_as_the_caller_sees_them(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        [$me, $other] = [$this->user(), $this->user()];
        ProfileFields::register('pf_chat', 1, ['online' => 'public', 'show_chat' => 'self'],
            fn (Collection $users) => $users->mapWithKeys(fn (User $u) => [$u->id => ['online' => true, 'show_chat' => true]])->all());
        Sanctum::actingAs($me);

        $mine = $this->getJson('api/profile/get/' . $me->id)->assertOk()->json('data');
        $theirs = $this->getJson('api/profile/get/' . $other->id)->assertOk()->json('data');

        $this->assertSame(['v' => 1, 'online' => true, 'show_chat' => true], $mine['extensions']['pf_chat']);
        $this->assertSame(['v' => 1, 'online' => true], $theirs['extensions']['pf_chat']);
        $this->assertArrayHasKey('id', $mine, 'the core fields are still there');
    }

    /** my-data is the user's own profile too (MyDataResource: my-data, bootstrap, login) */
    public function test_my_data_carries_the_users_own_extensions(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        $me = $this->user();
        ProfileFields::register('pf_wallet', 1, ['coins' => 'self', 'secret' => 'admin'],
            fn (Collection $users) => $users->mapWithKeys(fn (User $u) => [$u->id => ['coins' => 7, 'secret' => 'x']])->all());
        Sanctum::actingAs($me);

        $data = $this->getJson('api/my-data')->assertOk()->json('data');

        $this->assertSame(['v' => 1, 'coins' => 7], $data['extensions']['pf_wallet'], 'self sees self, never admin');
    }
}
