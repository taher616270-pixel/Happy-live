<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Http\Controllers\SettingsController;
use App\Models\Admin;
use App\Support\SettingsGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * SEC-1, the generic savers: SettingsController::update and ::updateAppConfig persist whatever keys the request names. A key
 * that is only LOOKALIKE-equal to a protected one under the settings.key collation (accent, fullwidth, zero-width space,
 * trailing space, other case) used to pass the exact-text protection checks and write the real row. For every protected key
 * x every spelling x row present/absent, nothing of the protected row moves and no lookalike row is created.
 */
final class SettingsSaversKeyBypassTest extends TestCase
{
    use DatabaseTransactions;

    /** a money kill-switch, a gateway secret, a base secret, a gateway activation switch */
    private const PROTECTED = ['stripe_secret_key', 'pusher_secret', 'is_strip_active'];

    /** @return array<string,string> label => function of the key */
    private static function spellings(string $key): array
    {
        $mid = intdiv(strlen($key), 2);

        return [
            'accent' => substr($key, 0, -1) . "\u{00E9}",
            'fullwidth' => "\u{FF53}" . substr($key, 1),
            'zero-width space' => $key . "\u{200B}",
            'zero-width space inside' => substr($key, 0, $mid) . "\u{200B}" . substr($key, $mid),
            'trailing space' => $key . ' ',
            'leading space' => ' ' . $key,
            'newline' => $key . "\n",
        ];
    }

    private function signInAsOwner(): void
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'sec1_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'sec1', 'type' => 'employee', 
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $perm = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => '*', 'slug' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    private function save(string $method, array $payload): void
    {
        $request = Request::create('/admin/settings', 'POST', $payload);
        $this->app->instance('request', $request);
        try {
            app(SettingsController::class)->{$method}($request);
        } catch (\Error | \BadMethodCallException $e) {
            // a call to a method that is not there is a defect of the saver, not a refusal: it must say so, not hide behind a row that did not move
            throw $e;
        } catch (\Throwable $e) {
            // a refusal or the redirect tail: only the rows are under test
        }
    }

    private function row(string $key): ?string
    {
        $v = DB::table('settings')->where('key', $key)->value('value');

        return $v === null ? null : (string) $v;
    }

    /** @return array<string,array{0:string,1:string,2:string,3:bool}> */
    public static function cases(): array
    {
        $out = [];
        foreach (['update', 'updateAppConfig'] as $method) {
            foreach (self::PROTECTED as $key) {
                // an other-case spelling of a key the page may write is that key (see the case test below); of a money key it is stripped
                $spellings = self::spellings($key) + ($key === 'stop_charge' ? ['upper case' => strtoupper($key), 'mixed case' => ucfirst($key)] : []);
                foreach ($spellings as $label => $spelled) {
                    foreach ([true, false] as $present) {
                        $out["$method $key $label " . ($present ? 'present' : 'absent')] = [$method, $key, $spelled, $present];
                    }
                }
            }
        }

        return $out;
    }

    /** @dataProvider cases */
    public function test_a_lookalike_key_moves_nothing(string $method, string $key, string $spelled, bool $present): void
    {
        $this->signInAsOwner();
        Cache::flush();
        $present
            ? DB::table('settings')->updateOrInsert(['key' => $key], ['value' => 'ORIGINAL', 'created_at' => now(), 'updated_at' => now()])
            : DB::table('settings')->where('key', $key)->delete();

        $this->save($method, [$spelled => 'HACKED', 'sec1_probe' => 'kept']);

        $this->assertSame($present ? 'ORIGINAL' : null, $this->row($key), "$key was moved through the spelling");
        $this->assertSame('kept', $this->row('sec1_probe'), 'the rest of the page is still saved');
        $this->assertSame($present ? 1 : 0, DB::table('settings')->where('key', $key)->count(), 'the collation folds the protected key onto more or fewer than its own row');
        $this->assertNull(DB::table('settings')->where('key', $spelled)->where('value', 'HACKED')->value('id'), 'the hacked value was stored');
    }

    /** @return array<string,array{0:string}> */
    public static function savers(): array
    {
        return ['update' => ['update'], 'updateAppConfig' => ['updateAppConfig']];
    }

    public function test_the_legitimate_spelling_of_a_non_protected_key_still_saves_in_both_savers(): void
    {
        $this->signInAsOwner();

        foreach (['update', 'updateAppConfig'] as $method) {
            $this->save($method, ['stop_someFlag' => 'on-' . $method]);
            $this->assertSame('on-' . $method, $this->row('stop_someFlag'), "$method: an upper-case letter is legitimate");
        }
        $this->assertTrue(SettingsGuard::isValidKey('stop_someFlag'));
    }

}
