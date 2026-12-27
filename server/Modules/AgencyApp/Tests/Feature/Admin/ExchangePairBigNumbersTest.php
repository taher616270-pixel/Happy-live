<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Helpers\ExchangePairHelper;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Salim 11-17 (big numbers): the admin's exchange pair "X diamonds = Y coins" reaches 9e15 on both sides and is judged in whole numbers, never
 * through a float; a figure sent as a float or as decimal text is taken only when it is whole.
 */
final class ExchangePairBigNumbersTest extends TestCase
{
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;

    private const KEYS = ['exchange_min_diamonds', 'exchange_coins_for_min', 'exchange_coin_percentage'];

    public function test_the_pair_is_judged_in_whole_numbers_up_to_the_limit(): void
    {
        $max = ExchangePairHelper::MAX_PAIR_VALUE;
        $this->assertSame(9_000_000_000_000_000, $max);
        $this->assertSame(100, ExchangePairHelper::equivalentPercentage($max, $max), 'the limit on both sides');
        $this->assertSame(80, ExchangePairHelper::equivalentPercentage(100_000_000_000, 80_000_000_000));
        $this->assertSame(7, ExchangePairHelper::equivalentPercentage(100_000_000_000_000, 7_000_000_000_000), 'a percent whose float (0.07) is not exact');
        $this->assertNull(ExchangePairHelper::equivalentPercentage($max + 1, 1), 'past the limit');
        $this->assertNull(ExchangePairHelper::equivalentPercentage(1, $max + 1));
        $this->assertNull(ExchangePairHelper::equivalentPercentage(3, 1), 'no whole percent gives 1 coin for 3 diamonds');
        $this->assertNull(ExchangePairHelper::equivalentPercentage(0, 1));
    }

    public function test_a_figure_is_taken_only_when_it_is_whole(): void
    {
        foreach ([[9_000_000_000_000_000, 9_000_000_000_000_000], ['100000000000', 100_000_000_000], ['100000000000.00', 100_000_000_000], [' 007 ', 7], [5.0, 5], [1, 1]] as [$in, $out]) {
            $this->assertSame($out, ExchangePairHelper::wholeNumber($in), var_export($in, true));
        }
        foreach ([9_000_000_000_000_001, '9000000000000001', 1.5, '1.5', '1e5', '-5', 0, '0', '', 'abc', null, 9007199254740992.0, INF, NAN, [1]] as $in) {
            $this->assertNull(ExchangePairHelper::wholeNumber($in), var_export($in, true));
        }
    }

    public function test_the_admin_saves_a_pair_at_the_limit_and_a_pair_past_it_is_refused(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('admin_users') || ! Schema::hasTable('settings')) {
            $this->markTestSkipped('needs the MySQL admin schema');
        }
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles();
        $saved = DB::table('settings')->whereIn('key', self::KEYS)->get()->map(fn ($r) => (array) $r)->all();
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'ex_' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'exchange admin',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $admin = Admin::findOrFail($id);

        try {
            $value = fn (string $key) => DB::table('settings')->where('key', $key)->value('value');

            $this->actingAs($admin, 'admin')->post('/admin/exchange-coins', ['exchange_min_diamonds' => '9000000000000000', 'exchange_coins_for_min' => '9000000000000000.00'])->assertRedirect();
            $this->assertSame(['9000000000000000', '9000000000000000', '100'], [(string) $value('exchange_min_diamonds'), (string) $value('exchange_coins_for_min'), (string) $value('exchange_coin_percentage')]);

            Cache::flush();
            $this->actingAs($admin, 'admin')->post('/admin/exchange-coins', ['exchange_min_diamonds' => '9000000000000001', 'exchange_coins_for_min' => '9000000000000001'])->assertRedirect();
            $this->assertSame('9000000000000000', (string) $value('exchange_min_diamonds'), 'a pair past the limit is not stored');

            $this->actingAs($admin, 'admin')->post('/admin/exchange-coins', ['exchange_min_diamonds' => '1.5', 'exchange_coins_for_min' => '3'])->assertRedirect();
            $this->assertSame('9000000000000000', (string) $value('exchange_min_diamonds'), 'a fraction is not stored');
        } finally {
            DB::table('settings')->whereIn('key', self::KEYS)->delete();
            foreach ($saved as $row) {
                DB::table('settings')->insert($row);
            }
            DB::table('admin_role_users')->where('user_id', $id)->delete();
            DB::table('admin_users')->where('id', $id)->delete();
            $this->restoreAppSettingsFiles();
            Cache::flush();
        }
    }
}
