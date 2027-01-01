<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Domain\Services\HomeService;
use App\Helpers\UserCommon;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Modules\Vip\Services\PrivilegeGate;
use Modules\Vip\Support\Privileges\PrivilegeSwitches;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Tests\TestCase;

/**
 * #1309 phase 2: the settings button really works. PrivilegeGate::has answers true only while the user holds the privilege through an
 * active VIP AND he has not switched that type off, for the types his switch governs: 13 (hide country), 18 (coloured name), 19 (hide
 * visits), 20 (hide last seen). It used to answer true for anyone whose VIP level carried the flag,
 * whatever he pressed: the button wrote the pack and nobody read it.
 */
final class PrivilegeSwitchEnforcementTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use DatabaseTransactions;

    private const ALL = [13, 18, 19, 20];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        PrivilegeGate::make()->forget();
    }

    protected function tearDown(): void
    {
        // the DDL tests commit the open transaction: whatever they left (all named pe-*) is removed so no other test sees it
        $vips = DB::table('o_vips')->where('name', 'pe-vip')->pluck('id')->all();
        $users = DB::table('users_vips')->whereIn('vip_id', $vips)->pluck('user_id')->all();
        DB::table('user_privilege_switches')->whereIn('user_id', $users)->delete();
        DB::table('packs')->whereIn('user_id', $users)->delete();
        DB::table('users_vips')->whereIn('vip_id', $vips)->delete();
        DB::table('users')->whereIn('id', $users)->delete();
        DB::table('vip_prev')->whereIn('o_vip_id', $vips)->delete();
        DB::table('vip_privileges')->where('name', 'like', 'pe-%')->delete();
        DB::table('wares')->where('name', 'like', 'pe-w%')->delete();
        DB::table('o_vips')->whereIn('id', $vips)->delete();
        parent::tearDown();
    }

    /** a user with an ACTIVE VIP (in use, with an end) whose level carries every behaviour above */
    private function holder(): User
    {
        $taken = array_merge(DB::table('wares')->pluck('level')->all(), DB::table('o_vips')->pluck('level')->all());
        $level = array_values(array_diff(range(40, 120), array_map('intval', $taken)))[0];
        $vipId = DB::table('o_vips')->insertGetId(['level' => $level, 'name' => 'pe-vip', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        foreach (self::ALL as $type) {
            $pid = DB::table('vip_privileges')->insertGetId(['name' => "pe-{$type}", 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $pid]);
        }
        $user = User::factory()->create();
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => $vipId, 'level' => $level, 'type' => 1, 'qty' => 1, 'days' => 7, 'is_used' => 1, 'using' => 1, 'num_used' => 1,
            'expire' => now()->addDays(7)->timestamp, 'receive_type' => 'pe-test', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    private function choose(User $user, int $type, bool $on): void
    {
        app(PrivilegeSwitches::class)->set((int) $user->id, $type, $on);
        PrivilegeGate::make()->forget();
    }

    private function answers(User $user): array
    {
        $gate = PrivilegeGate::make();

        return array_combine(self::ALL, array_map(fn ($t) => $gate->has($user, $t), self::ALL));
    }

    public function test_a_switched_off_type_answers_false_while_the_vip_is_active(): void
    {
        $user = $this->holder();
        $this->assertSame(array_fill_keys(self::ALL, true), $this->answers($user), 'he never chose: everything is on');

        $this->choose($user, 13, false);

        $this->assertFalse(PrivilegeGate::make()->has($user, 13), 'the bug: an active VIP + a switch that is off used to answer true');
    }

    public function test_off_on_and_back_for_each_of_the_four_types_and_only_that_type(): void
    {
        foreach ([13, 18, 19, 20] as $type) {
            $user = $this->holder();

            $this->choose($user, $type, false);
            $expected = array_fill_keys(self::ALL, true);
            $expected[$type] = false;
            $this->assertSame($expected, $this->answers($user), "off {$type}: only {$type} goes false");

            $this->choose($user, $type, true);
            $this->assertSame(array_fill_keys(self::ALL, true), $this->answers($user), "back on {$type}");
        }
    }

    public function test_the_vip_main_button_off_makes_every_type_false_whatever_the_switches_say(): void
    {
        $user = $this->holder();
        $this->assertSame(array_fill_keys(self::ALL, true), $this->answers($user));

        DB::table('users_vips')->where('user_id', $user->id)->update(['is_used' => 0, 'using' => 0]);   // the main button: the subscription off
        PrivilegeGate::make()->forget();

        $this->assertSame(array_fill_keys(self::ALL, false), $this->answers($user->fresh()));

        $this->choose($user, 13, true);
        $this->assertFalse(PrivilegeGate::make()->has($user->fresh(), 13), 'a switch that is on does not bring a VIP that is off back');
    }

    public function test_an_expired_vip_holds_nothing_even_with_every_switch_on(): void
    {
        $user = $this->holder();
        DB::table('users_vips')->where('user_id', $user->id)->update(['expire' => time() - 10]);
        PrivilegeGate::make()->forget();

        $this->assertSame(array_fill_keys(self::ALL, false), $this->answers($user->fresh()));
    }

    public function test_the_choice_survives_a_new_subscription_and_holds_for_the_next_one(): void
    {
        $user = $this->holder();
        $this->choose($user, 19, false);
        DB::table('users_vips')->where('user_id', $user->id)->update(['deleted_at' => now()]);   // the subscription is over
        $next = DB::table('o_vips')->orderByDesc('id')->first();
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => $next->id, 'level' => $next->level, 'type' => 1, 'qty' => 1, 'days' => 7, 'is_used' => 1, 'using' => 1, 'num_used' => 1,
            'expire' => now()->addDays(7)->timestamp, 'receive_type' => 'pe-next', 'created_at' => now(), 'updated_at' => now(),
        ]);
        PrivilegeGate::make()->forget();

        $this->assertFalse(PrivilegeGate::make()->has($user->fresh(), 19), 'one answer per user and type, not per subscription');
        $this->assertTrue(PrivilegeGate::make()->has($user->fresh(), 18));
    }

    public function test_a_list_of_users_is_answered_from_one_preload_with_each_users_own_choice(): void
    {
        $a = $this->holder();
        $b = $this->holder();
        $this->choose($a, 13, false);
        PrivilegeGate::make()->forget();

        $a = $a->fresh();
        $b = $b->fresh();
        PrivilegeGate::make()->preload([$a->id, $b->id]);
        $queries = 0;
        DB::listen(function () use (&$queries) { $queries++; });

        $this->assertFalse(PrivilegeGate::make()->has($a, 13));
        $this->assertTrue(PrivilegeGate::make()->has($b, 13));
        $this->assertSame(0, $queries, 'the answers come from memory after the preload');
    }


    /** a list that draws nine people (the moments feed: nine authors) asks the page's ids once by the payload key and then reads no VIP table for any card */
    public function test_the_payload_key_loads_the_page_once_and_the_nine_cards_read_nothing(): void
    {
        $users = [];
        foreach (range(1, 9) as $i) {
            $users[] = $this->holder();
        }
        $this->choose($users[0], 13, false);
        $users = array_map(fn (User $u) => $u->fresh(), $users);
        PrivilegeGate::make()->forget();
        $vipStatements = 0;
        DB::listen(function ($q) use (&$vipStatements) {
            $vipStatements += str_contains($q->sql, 'users_vips') || str_contains($q->sql, 'user_privilege_switches') ? 1 : 0;
        });

        \App\Support\UserPayload::value(null, 'privileges_preload', array_map(fn (User $u) => $u->id, $users), null);
        $afterPreload = $vipStatements;
        $answers = array_map(fn (User $u) => PrivilegeGate::make()->has($u, 13), $users);

        $this->assertLessThanOrEqual(3, $afterPreload, 'the whole page costs a few statements: the levels, the kinds every level has, the switches');
        $this->assertSame($afterPreload, $vipStatements, 'then nine cards ask and read nothing more');
        $this->assertSame([false, true, true, true, true, true, true, true, true], $answers, 'each author answers by his own level and his own switch');
    }

    public function test_a_base_without_the_vip_feature_never_switches_anything_off(): void
    {
        $user = $this->holder();
        $this->app->instance(PrivilegeSwitches::class, new \Modules\Vip\Support\Privileges\NullPrivilegeSwitches());
        DB::table('user_privilege_switches')->insert(['user_id' => $user->id, 'type' => 13, 'is_on' => 0, 'created_at' => now(), 'updated_at' => now()]);
        PrivilegeGate::make()->forget();

        $this->assertTrue(PrivilegeGate::make()->has($user, 13));
    }

    public function test_the_by_id_paths_and_a_user_with_packs_loaded_follow_the_switch_too(): void
    {
        $user = $this->holder();
        $this->choose($user, 19, false);

        // hide-my-visit and the old pack readers ask by id
        $this->assertFalse(\Modules\Mall\Services\Packs\PackAccessService::checkPackPrev($user->id, 19), 'a visit is recorded when hiding is off');
        $this->assertFalse(PrivilegeGate::make()->hasForId($user->id, 19));
        $this->assertTrue(\Modules\Mall\Services\Packs\PackAccessService::checkPackPrev($user->id, 18));

        // a list that eager-loaded the packs takes the other branch of the same question
        $loaded = User::with('packs')->findOrFail($user->id);
        $this->assertFalse(PrivilegeGate::make()->has($loaded, 19));
        $this->assertTrue(PrivilegeGate::make()->has($loaded, 18));
        $this->assertTrue(PrivilegeGate::make()->holds($loaded, 19), 'holds it, switched off');
    }

    public function test_a_missing_switch_table_answers_everything_on_instead_of_a_500(): void
    {
        $user = $this->holder();
        $logged = false;
        \Illuminate\Support\Facades\Log::shouldReceive('error')->atLeast()->once()->andReturnUsing(function () use (&$logged) { $logged = true; });
        // DDL commits the open test transaction: the rows above are written first, and the table is put back in finally
        DB::statement('RENAME TABLE user_privilege_switches TO user_privilege_switches_gone');
        try {
            PrivilegeGate::make()->forget();
            $answers = $this->answers($user);
        } finally {
            DB::statement('RENAME TABLE user_privilege_switches_gone TO user_privilege_switches');
        }

        $this->assertSame(array_fill_keys(self::ALL, true), $answers);
        $this->assertTrue($logged);
    }

    public function test_only_a_missing_table_is_tolerated_anything_else_reaches_the_caller(): void
    {
        $e = new \Illuminate\Database\QueryException('mysql', 'insert ...', [], new \PDOException('Deadlock found'));
        $e->errorInfo = [40001, 1213, 'Deadlock found'];
        $port = new \Modules\Vip\Services\EloquentPrivilegeSwitches();
        $m = new \ReflectionMethod($port, 'onlyMissingTable');
        $m->setAccessible(true);

        $this->expectException(\Illuminate\Database\QueryException::class);
        $m->invoke(null, $e);
    }

    public function test_a_broken_switch_table_that_is_not_just_missing_is_not_hidden(): void
    {
        $this->holder();
        DB::statement('ALTER TABLE user_privilege_switches CHANGE is_on is_on_gone TINYINT(1) NOT NULL DEFAULT 1');
        try {
            $this->expectException(\Illuminate\Database\QueryException::class);
            app(PrivilegeSwitches::class)->offTypes([1]);
        } finally {
            DB::statement('ALTER TABLE user_privilege_switches CHANGE is_on_gone is_on TINYINT(1) NOT NULL DEFAULT 1');
        }
    }

    public function test_the_coloured_name_loses_its_colour_when_the_user_switches_it_off(): void
    {
        $user = $this->holder();
        DB::table('vip_privileges')->where('type', 18)->where('name', 'pe-18')->update(['color' => '#ff0000']);
        PrivilegeGate::make()->forget();
        $this->assertSame('#ff0000', PrivilegeGate::make()->color($user, 18));

        $this->choose($user, 18, false);
        $this->assertSame('', PrivilegeGate::make()->color($user, 18), 'switched off: no colour');

        $this->choose($user, 18, true);
        $this->assertSame('#ff0000', PrivilegeGate::make()->color($user, 18), 'and back');
    }

    public function test_the_switches_of_users_outside_the_asked_list_are_never_read(): void
    {
        $a = $this->holder();
        $b = $this->holder();
        $this->choose($b, 13, false);
        $port = app(PrivilegeSwitches::class);

        $this->assertSame([], $port->offTypes([$a->id]), 'B is off but was not asked about');
        $this->assertSame([$b->id => [13 => true]], $port->offTypes([$a->id, $b->id]));

        PrivilegeGate::make()->forget();
        PrivilegeGate::make()->preload([$a->id]);
        $this->assertTrue(PrivilegeGate::make()->has($a->fresh(), 13), 'A is on');
        $this->assertFalse(PrivilegeGate::make()->has($b->fresh(), 13), 'B asked later still answers from his own switch');
    }

    public function test_the_reader_port_gives_the_colour_by_user_or_id_and_the_null_reader_gives_none(): void
    {
        $user = $this->holder();
        DB::table('vip_privileges')->where('type', 18)->where('name', 'pe-18')->update(['color' => '#00ff00']);
        PrivilegeGate::make()->forget();
        $reader = new \Modules\Vip\Services\GatePrivilegeReader();

        $this->assertSame('#00ff00', $reader->color($user, 18));
        $this->assertSame('#00ff00', $reader->color($user->id, 18));
        $this->assertSame('#00ff00', $reader->color((string) $user->id, 18));
        $this->assertSame('', $reader->color(null, 18));
        $this->assertSame('', $reader->color('abc', 18));
        $this->assertSame('', $reader->color(User::factory()->create(), 18), 'no VIP, no colour');
        $this->assertSame('', (new \Modules\Vip\Support\Privileges\NullPrivilegeReader())->color($user, 18));

        $this->choose($user, 18, false);
        $this->assertSame('', $reader->color($user, 18), 'switched off');
    }

    public function test_every_coloured_name_helper_reads_the_privilege_colour_not_a_ware_and_follows_the_switch(): void
    {
        $user = $this->holder();
        $level = (int) DB::table('users_vips')->where('user_id', $user->id)->value('level');
        DB::table('vip_privileges')->where('type', 18)->where('name', 'pe-18')->update(['color' => '#ffb300']);
        Ware::create(['type' => 18, 'get_type' => 1, 'level' => $level, 'name' => 'pe-w18', 'price' => 1, 'expire' => 5, 'enable' => 1, 'show_img' => 'x.png', 'color' => '#000001', 'is_active_for_vip' => 1]);
        PrivilegeGate::make()->forget();
        $user = $user->fresh();

        $this->assertSame('#ffb300', \App\Support\FeatureCalls::call('vip.card', '', 'ware', $user, ['type' => 18, 'item' => 'color', 'isLatest' => false]), 'not the ware colour');
        $this->assertSame('#ffb300', \App\Support\FeatureCalls::call('vip.card', '', 'ware', $user->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]));
        $this->assertSame('#ffb300', \App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $user, ['type' => 18, 'item' => 'color', 'isLatest' => false]));
        $this->assertSame('#ffb300', \App\Support\FeatureCalls::call('vip.card', '', 'colorV2', $user, ['type' => 18]));
        $this->assertSame('#ffb300', \App\Support\FeatureCalls::call('vip.card', '', 'colorV2', new \Illuminate\Http\Resources\Json\JsonResource($user), ['type' => 18]), 'a resource wrapping the user, as the relation cards pass it');

        $this->choose($user, 18, false);
        $this->assertSame('', \App\Support\FeatureCalls::call('vip.card', '', 'ware', $user, ['type' => 18, 'item' => 'color', 'isLatest' => false]));
        $this->assertNull(\App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $user, ['type' => 18, 'item' => 'color', 'isLatest' => false]), 'V2 keeps null for none');
        $this->assertSame('', \App\Support\FeatureCalls::call('vip.card', '', 'colorV2', $user, ['type' => 18]));

        $plain = User::factory()->create();
        $this->assertSame('', \App\Support\FeatureCalls::call('vip.card', '', 'ware', $plain, ['type' => 18, 'item' => 'color', 'isLatest' => false]));
        $this->assertNull(\App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $plain, ['type' => 18, 'item' => 'color', 'isLatest' => false]));
        $this->assertSame('', \App\Support\FeatureCalls::call('vip.card', '', 'colorV2', $plain, ['type' => 18]));
    }

    public function test_the_worn_vip_part_of_the_user_payload_belongs_to_the_vip_feature(): void
    {
        $this->assertSame('vip', \App\Support\UserPayload::registered()['worn_vip'], 'registered by the VIP feature, not the store');
        $this->assertSame(['vip_img' => '', 'colored_name' => ''], \App\Support\UserPayload::value(new \stdClass(), 'no_such_part', User::factory()->create(), ['vip_img' => '', 'colored_name' => '']), 'the caller default is what a base without the part gets');
    }
    /** the VIP statements of drawing `users/details` for $n users (the repository's read and the user cards of that answer) */
    private function vipStatementsOfUsersDetails(int $n): int
    {
        $users = [];
        foreach (range(1, $n) as $i) {
            $users[] = $this->holder();
        }
        PrivilegeGate::make()->forget();
        $statements = 0;
        DB::listen(function ($q) use (&$statements) {
            $statements += preg_match('/users_vips|user_privilege_switches|vip_prev|vip_privileges/', $q->sql) ? 1 : 0;
        });

        $found = app(\App\Domain\Repositories\UserRepository::class)->getUsersWithDetails(array_map(fn (User $u) => $u->id, $users));
        $answer = \App\Http\Resources\Api\V1\UserResource::collection($found)->toArray(request());
        $this->assertCount($n, $answer);

        return $statements;
    }

    /** users/details asked the privileges per card (2 reads each: 2 users = 5 statements, 10 users = 21): now the page's ids are asked once, so the count does not grow with the people */
    public function test_users_details_reads_the_vip_tables_the_same_number_of_times_for_two_users_and_ten(): void
    {
        $two = $this->vipStatementsOfUsersDetails(2);
        $ten = $this->vipStatementsOfUsersDetails(10);

        $this->assertSame($two, $ten, "VIP statements: {$two} for 2 users, {$ten} for 10");
        $this->assertLessThanOrEqual(5, $ten);
    }
}
