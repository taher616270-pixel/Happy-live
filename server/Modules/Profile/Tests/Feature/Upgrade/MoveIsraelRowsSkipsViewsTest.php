<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Upgrade;

use Illuminate\Support\Facades\DB;
use Modules\Profile\Database\UpgradeTasks\MoveIsraelRowsToPalestine;
use Modules\Profile\PersonalData\Entities\Country;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * A report view with a `country_id` column and a GROUP BY is not updatable (MySQL 1288). The upgrade task looks at BASE TABLEs only, so such a view on a
 * client's database does not make `feature:upgrade` fail on every run. CREATE VIEW commits, so this test does NOT use DatabaseTransactions: everything it
 * makes (the view, the rows, a Palestine row it had to add) is removed in `finally`.
 */
#[Group('needs:PaymentGateways')]
final class MoveIsraelRowsSkipsViewsTest extends TestCase
{
    private const VIEW = 'zz_il_report_view';

    public function test_a_grouped_view_over_a_country_id_column_does_not_stop_the_task(): void
    {
        DB::statement('DROP VIEW IF EXISTS `' . self::VIEW . '`');
        $madePs = null;
        $il = null;
        $charge = null;
        try {
            $ps = (int) Country::where('iso', 'PS')->value('id');
            if ($ps === 0) {
                $madePs = $ps = (int) Country::create(['iso' => 'PS', 'iso3' => 'PSE', 'e_name' => 'Palestine', 'name' => 'P', 'phone_code' => '+970', 'status' => 1])->id;
            }
            $il = (int) Country::create(['iso' => 'IL', 'iso3' => 'ISR', 'e_name' => 'Israel', 'name' => 'X', 'phone_code' => '+972', 'status' => 1])->id;
            $charge = (int) DB::table('charge_countries')->insertGetId(['country_id' => $il, 'created_at' => now(), 'updated_at' => now()]);
            DB::statement('CREATE VIEW `' . self::VIEW . '` AS SELECT country_id, COUNT(*) AS n FROM charge_countries GROUP BY country_id');

            (new MoveIsraelRowsToPalestine())->run();

            $this->assertSame($ps, (int) DB::table('charge_countries')->where('id', $charge)->value('country_id'), 'the real table moved');
            $this->assertFalse(Country::whereKey($il)->exists(), 'the Israel row is gone');
        } finally {
            DB::statement('DROP VIEW IF EXISTS `' . self::VIEW . '`');
            if ($charge !== null) {
                DB::table('charge_countries')->where('id', $charge)->delete();
            }
            if ($il !== null) {
                DB::table('countries')->where('id', $il)->delete();
            }
            if ($madePs !== null) {
                DB::table('countries')->where('id', $madePs)->delete();
            }
        }
    }
}
