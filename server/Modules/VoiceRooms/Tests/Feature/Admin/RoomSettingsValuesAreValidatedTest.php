<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use Modules\VoiceRooms\Admin\Controllers\RoomSettingsController;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#594. The prices and limits RoomSettingsController::store saves are
 * read straight into money and room logic, and used to be stored unchecked: private_comment_price
 * '-5', paid_room_amount 'abc', max_room_admin '999999999999'. RoomRepoService::chargeCoins() does
 * nothing below 1 coin, so a bad price made the paid feature silently free. Every owned key now has a
 * rule by its kind, checked before anything is written; a refused request writes nothing at all.
 */
class RoomSettingsValuesAreValidatedTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function platformAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i594_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'issue 594',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function save(array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->platformAdmin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/room-settings', $data + ['_token' => csrf_token()]);
    }

    private function config(string $name): ?string
    {
        return DB::table('configs')->where('name', $name)->value('value');
    }

    /** the three cases of the review, plus the rest of the same kind */
    public static function badValues(): array
    {
        return [
            'negative price' => ['private_comment_price', '-5'],
            'zero price that must debit' => ['private_comment_price', '0'],
            'text price' => ['paid_room_amount', 'abc'],
            'negative paid room price' => ['paid_room_amount', '-1'],
            'huge limit' => ['max_room_admin', '999999999999'],
            'zero limit' => ['max_room_admin', '0'],
            'decimal limit' => ['max_room_admin', '2.5'],
            'text special bar' => ['special_message_coin', 'x'],
            'flag that is not a flag' => ['paid_room', 'maybe'],
            'show flag out of range' => ['show_room', '7'],
            'rule as an array' => ['room_rule', ['a']],
            'empty rule' => ['room_rule', ''],
        ];
    }

    /** @dataProvider badValues */
    public function test_a_bad_value_is_refused_with_422_and_not_written($key, $value): void
    {
        DB::table('configs')->updateOrInsert(['name' => $key], ['value' => 'orig']);

        $response = $this->save([$key => $value]);

        $this->assertSame(422, $response->getStatusCode(), $key);
        $this->assertSame('orig', $this->config($key), "{$key} was written");
    }

    public function test_one_bad_value_next_to_good_ones_stops_the_whole_save(): void
    {
        \Modules\VoiceRooms\Entities\RoomRule::write('before');

        $response = $this->save(['room_rule' => 'after', 'max_room_admin' => '999999999999']);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('before', \Modules\VoiceRooms\Entities\RoomRule::text(), 'the good half of a refused request was still saved');
    }

    public function test_a_paid_room_without_a_price_is_refused(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'paid_room'], ['value' => '0']);
        DB::table('configs')->updateOrInsert(['name' => 'paid_room_amount'], ['value' => '0']);

        foreach ([['paid_room' => '1', 'paid_room_amount' => '0'], ['paid_room' => '1']] as $request) {
            $response = $this->save($request);

            $this->assertSame(422, $response->getStatusCode(), json_encode($request));
            $this->assertArrayHasKey('paid_room_amount', $response->json('errors'));
        }
        $this->assertSame('0', $this->config('paid_room'), 'a free paid room was switched on');
    }

    public function test_the_price_stored_earlier_counts_when_the_request_only_switches_it_on(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'paid_room_amount'], ['value' => '40']);

        $response = $this->save(['paid_room' => '1']);

        $this->assertLessThan(400, $response->getStatusCode());
        $this->assertSame('1', $this->config('paid_room'));
    }

    public function test_switching_a_paid_room_off_needs_no_price(): void
    {
        $response = $this->save(['paid_room' => '0', 'paid_room_amount' => '']);

        $this->assertLessThan(400, $response->getStatusCode());
        $this->assertSame('0', $this->config('paid_room'));
    }

    public function test_good_values_are_saved(): void
    {
        $good = [
            'paid_room' => '1', 'paid_room_amount' => '250', 'room_rule' => 'be kind',
            'private_comment_price' => '15',
            'special_message_coin' => '50', 'max_room_admin' => '12', 'show_room' => '1', 'new_room_days' => '7',
        ];
        $this->assertSame([], array_values(array_diff(RoomSettingsController::OWNED_KEYS, array_keys($good))), 'a key is missing from this check');

        $response = $this->save($good);

        $this->assertLessThan(400, $response->getStatusCode());
        foreach ($good as $key => $value) {
            $stored = match ($key) {
                'room_rule' => \Modules\VoiceRooms\Entities\RoomRule::text(),
                default => $this->config($key),
            };
            $this->assertSame($value, $stored, $key);
        }
    }

    public function test_every_owned_key_has_a_value_rule(): void
    {
        $rules = (new \ReflectionClassConstant(RoomSettingsController::class, 'VALUE_RULES'))->getValue();

        $this->assertSame([], array_values(array_diff(RoomSettingsController::OWNED_KEYS, array_keys($rules))), 'an owned key has no value rule');
        $this->assertSame([], array_values(array_diff(array_keys($rules), RoomSettingsController::OWNED_KEYS)), 'a rule names a key the screen does not own');
    }
}
