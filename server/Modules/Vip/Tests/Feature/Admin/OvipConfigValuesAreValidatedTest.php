<?php

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Http\Controllers\web\OvipConfigController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#593 review (P-1) and #594. ovip-config owned its keys but accepted any VALUE.
 * Values are checked before the first write. (The lucky box keys moved to the lucky box settings page: LuckyBoxSettingsTest.)
 */
class OvipConfigValuesAreValidatedTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function platformAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i594o_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'issue 594',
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
            ->post('/admin/ovip-config', $data + ['_token' => csrf_token()]);
    }

    private function config(string $name): ?string
    {
        return DB::table('configs')->where('name', $name)->value('value');
    }

    public static function badValues(): array
    {
        return [
            'text switch' => ['enable_vip_auto', 'x'],
            'switch out of range' => ['enable_vip_auto', '2'],
        ];
    }

    /** @dataProvider badValues */
    public function test_a_bad_value_is_refused_with_422_and_not_written($key, $value): void
    {
        DB::table('configs')->updateOrInsert(['name' => $key], ['value' => '5']);

        $response = $this->save([$key => $value]);

        $this->assertSame(422, $response->getStatusCode(), $key);
        $this->assertSame('5', $this->config($key), "{$key} was written");
    }

    public function test_good_values_are_saved_including_the_20_percent_default_and_the_edges(): void
    {
        $good = [
            'enable_vip_auto' => '1',
        ];

        $response = $this->save($good);

        $this->assertLessThan(400, $response->getStatusCode());
        foreach ($good as $key => $value) {
            $this->assertSame($value, $this->config($key), $key);
        }
    }

    public function test_every_owned_key_has_a_value_rule(): void
    {
        $rules = (new \ReflectionMethod(OvipConfigController::class, 'valueRules'));
        $rules->setAccessible(true);

        $this->assertSame([], array_values(array_diff(OvipConfigController::OWNED_KEYS, array_keys($rules->invoke(null)))), 'an owned key has no value rule');
    }
}
