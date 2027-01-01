<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Center;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\SpecialId\Entities\SpecialIdNumber;
use Modules\Vip\Tests\Support\RegistersLegacyKinds;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Tracker 94 (owner 2026-11-27, ZG complaint "User not found" when gifting a VIP): the recipient lookup finds a person by the special id he wears and by one he
 * changed away from while he still holds it, accepts letters, and (a VIP is paid) never answers by the internal id nor by an ended or unworn number.
 */
final class VipRecipientFindsSpecialIdTest extends RegressionTestCase
{
    use DatabaseTransactions;
    use RegistersLegacyKinds;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Cache::flush();
    }

    private function u(array $a = []): User
    {
        return $this->makeUser($a + ['phone' => '+2010' . random_int(10000000, 99999999)]);
    }

    private function number(string $value, ?int $holder, ?int $startedAt, ?int $endsAt): SpecialIdNumber
    {
        return SpecialIdNumber::create([
            'value' => $value, 'price' => 1, 'days' => 30, 'enable' => 1, 'for_sale' => 1,
            'holder_user_id' => $holder, 'source' => 'buy', 'received_at' => now(), 'started_at' => $startedAt, 'ends_at' => $endsAt,
        ]);
    }

    private function wear(User $user, string $value, int $endsAt): SpecialIdNumber
    {
        $n = $this->number($value, $user->id, time() - 86400, $endsAt);
        DB::table('special_id_histories')->insert(['user_id' => $user->id, 'ware_id' => $n->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_special_ids')->where('user_id', $user->id)->delete();
        DB::table('user_special_ids')->insert(['user_id' => $user->id, 'ware_id' => $n->id, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);

        return $n;
    }

    private function lookup(string $typed)
    {
        return $this->getJson('/api/vips/recipient?number=' . rawurlencode($typed));
    }

    public function test_the_special_id_he_wears_finds_him_with_name_and_picture_and_letters_are_accepted(): void
    {
        $b = $this->u(['name' => 'Sara Special']);
        $value = 'VIP' . random_int(10000, 99999);
        $this->wear($b, $value, time() + 86400);
        Sanctum::actingAs($this->u());

        $data = $this->lookup($value)->assertOk()->json('data');
        $this->assertSame($b->id, $data['user_id']);
        $this->assertSame('Sara Special', $data['name']);
        $this->assertSame($value, $data['number'], 'what is shown is the special id he wears');
        $this->assertArrayHasKey('img', $data);
        $this->assertSame($b->id, $this->lookup(strtolower($value))->assertOk()->json('data.user_id'), 'typed in lower case, normalised like a stored one');
    }

    public function test_the_id_he_changed_away_from_but_still_holds_finds_him_too(): void
    {
        $b = $this->u();
        $old = 'CHO' . random_int(10000, 99999);
        $new = 'CHN' . random_int(10000, 99999);
        $a = $this->number($old, $b->id, time() - 5 * 86400, time() + 86400);
        DB::table('special_id_histories')->insert(['user_id' => $b->id, 'ware_id' => $a->id, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->wear($b, $new, time() + 86400);
        Sanctum::actingAs($this->u());

        $this->assertSame($b->id, $this->lookup($old)->assertOk()->json('data.user_id'));
        $this->assertSame($b->id, $this->lookup($new)->assertOk()->json('data.user_id'));
    }

    public function test_an_ended_number_and_one_never_worn_find_nobody(): void
    {
        $b = $this->u();
        $ended = 'END' . random_int(10000, 99999);
        $waiting = 'WAI' . random_int(10000, 99999);
        $e = $this->number($ended, $b->id, time() - 90000, time() - 3600);
        DB::table('special_id_histories')->insert(['user_id' => $b->id, 'ware_id' => $e->id, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->number($waiting, $b->id, null, null);
        Sanctum::actingAs($this->u());

        $missing = $this->lookup('ZZZ' . random_int(10000, 99999))->assertStatus(404)->json();
        $this->assertSame($missing, $this->lookup($ended)->assertStatus(404)->json());
        $this->assertSame($missing, $this->lookup($waiting)->assertStatus(404)->json());
    }

    public function test_a_person_with_no_phone_is_found_by_his_uid_and_by_the_special_id_he_wears(): void
    {
        // owner 2026-11-30: a phone number has nothing to do with the VIP; a gift goes to any user
        $b = $this->u(['name' => 'No Phone', 'phone' => '', 'uid' => (string) random_int(70000000, 79999999)]);
        Sanctum::actingAs($this->u());

        $data = $this->lookup((string) $b->uid)->assertOk()->json('data');
        $this->assertSame($b->id, $data['user_id']);
        $this->assertSame('No Phone', $data['name']);

        $value = 'NP' . random_int(10000, 99999);
        $this->wear($b, $value, time() + 86400);
        $this->assertSame($b->id, $this->lookup($value)->assertOk()->json('data.user_id'));
    }

    public function test_a_person_with_a_phone_and_the_one_without_one_both_still_resolve_the_same_way(): void
    {
        $with = $this->u(['uid' => (string) random_int(70000000, 74999999)]);
        $without = $this->u(['phone' => '', 'uid' => (string) random_int(75000000, 79999999)]);
        Sanctum::actingAs($this->u());

        $this->assertSame($with->id, $this->lookup((string) $with->uid)->assertOk()->json('data.user_id'));
        $this->assertSame($without->id, $this->lookup((string) $without->uid)->assertOk()->json('data.user_id'));
    }

    public function test_the_internal_id_finds_nobody_when_the_person_has_another_public_number(): void
    {
        $b = $this->u(['uid' => (string) random_int(70000000, 79999999)]);
        Sanctum::actingAs($this->u());

        $missing = $this->lookup('99999999999')->assertStatus(404)->json();
        $this->assertSame($missing, $this->lookup((string) $b->id)->assertStatus(404)->json(), 'users.id is not a number people hold: a VIP must not reach somebody by it');
        $this->assertSame($b->id, $this->lookup((string) $b->uid)->assertOk()->json('data.user_id'), 'his public number does');
    }

    public function test_a_special_id_equal_to_another_persons_internal_id_names_the_holder_not_that_person(): void
    {
        $other = $this->u(['uid' => (string) random_int(70000000, 79999999)]);
        $holder = $this->u();
        $this->wear($holder, (string) $other->id, time() + 86400);
        Sanctum::actingAs($this->u());

        $this->assertSame($holder->id, $this->lookup((string) $other->id)->assertOk()->json('data.user_id'));
    }

    private ?int $lastVip = null;

    private function dedicate(string $typed, array $extra = []): int
    {
        // the test makes its own panel account: a fresh database holds none
        $admin = \App\Models\Admin::findOrFail((int) DB::table('admin_users')->insertGetId(['email' => 'qa-rcp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'qa', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]));
        $this->actingAs($admin, 'admin');
        $vip = \Modules\Vip\Entities\OVip::create(['name' => 'QA-RCP-' . uniqid(), 'level' => ((int) DB::table('o_vips')->max('level')) + 1, 'price' => 100, 'expire' => 30, 'img' => 'qa/vip.png']);
        (new \Modules\Vip\Admin\Actions\VipDedicateAction($vip->id))->handle(\Illuminate\Http\Request::create('/', 'POST', ['id' => $vip->id, 'days' => 5, 'user_uid' => $typed] + $extra));
        $this->lastVip = (int) $vip->id;

        return (int) DB::table('users_vips')->where('vip_id', $vip->id)->count();
    }

    public function test_the_panel_dedicate_form_takes_the_special_id_with_letters_and_never_the_internal_id(): void
    {
        $holder = $this->u(['uid' => (string) random_int(70000000, 79999999)]);
        $value = 'DSH' . random_int(10000, 99999);
        $this->wear($holder, $value, time() + 86400);

        $this->assertSame(1, $this->dedicate($value), 'a special id with letters reaches the holder');
        $this->assertSame(1, DB::table('users_vips')->where('user_id', $holder->id)->count());
        $this->assertSame(0, $this->dedicate((string) $holder->id), 'the internal id names nobody');
    }    public function test_the_typed_number_wins_over_a_users_id_posted_beside_it(): void
    {
        $holder = $this->u(['uid' => (string) random_int(70000000, 79999999)]);
        $other = $this->u(['uid' => (string) random_int(70000000, 79999999)]);
        $value = 'WIN' . random_int(10000, 99999);
        $this->wear($holder, $value, time() + 86400);

        $this->dedicate($value, ['user_id' => $other->id]);
        $this->assertSame([(int) $holder->id], DB::table('users_vips')->where('vip_id', $this->lastVip)->pluck('user_id')->map(fn ($v) => (int) $v)->all(), 'the grant goes to the holder of the typed number');

        $this->dedicate((string) $holder->uid, ['user_id' => $other->id]);
        $this->assertSame([(int) $holder->id], DB::table('users_vips')->where('vip_id', $this->lastVip)->pluck('user_id')->map(fn ($v) => (int) $v)->all(), 'a plain uid typed: still the holder, not the posted users.id');
    }    public function test_a_typed_number_that_names_nobody_refuses_even_with_a_real_users_id_beside_it(): void
    {
        $other = $this->u();

        $this->dedicate('NOP' . random_int(10000, 99999), ['user_id' => $other->id]);
        $this->assertSame(0, DB::table('users_vips')->where('vip_id', $this->lastVip)->count(), 'nobody holds the typed number: no VIP, not even to the posted users.id');
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $other->id)->count());

        $this->dedicate((string) $other->id, ['user_id' => $other->id]);
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $other->id)->count(), 'the internal id typed as the number names nobody either');
    }

    /** owner 2026-11-29 (tracker 144): one way to give a VIP from the panel, by the number people see; a posted users.id alone is refused */
    public function test_a_users_id_posted_without_the_typed_number_is_refused(): void
    {
        $user = $this->u(['uid' => (string) random_int(70000000, 79999999)]);
        $admin = \App\Models\Admin::findOrFail((int) DB::table('admin_users')->insertGetId(['email' => 'qa-rcp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'qa', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]));
        $this->actingAs($admin, 'admin');
        $vip = \Modules\Vip\Entities\OVip::create(['name' => 'QA-RCP-' . uniqid(), 'level' => ((int) DB::table('o_vips')->max('level')) + 1, 'price' => 100, 'expire' => 30, 'img' => 'qa/vip.png']);

        foreach ([['user_id' => $user->id], ['user_id' => (string) $user->id, 'user_uid' => ''], ['user_id' => [$user->id]]] as $post) {
            $answer = (new \Modules\Vip\Admin\Actions\VipDedicateAction($vip->id))->handle(\Illuminate\Http\Request::create('/', 'POST', ['id' => $vip->id, 'days' => 5] + $post))->send()->getData(true);
            $this->assertNotSame('success', $answer['toastr']['type'] ?? null, json_encode($post));
        }
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $user->id)->count(), 'a raw users.id granted a VIP');

        // the same person by his number is still served
        (new \Modules\Vip\Admin\Actions\VipDedicateAction($vip->id))->handle(\Illuminate\Http\Request::create('/', 'POST', ['id' => $vip->id, 'days' => 5, 'user_uid' => (string) $user->uid]));
        $this->assertSame(1, DB::table('users_vips')->where('user_id', $user->id)->count());
    }
}
