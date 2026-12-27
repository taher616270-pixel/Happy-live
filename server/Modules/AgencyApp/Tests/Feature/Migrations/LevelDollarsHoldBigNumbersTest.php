<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Migrations;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/** Salim 11-17: a level's old dollar figure (targets.usd) is DECIMAL(12,2), past the $999,999.99 of DECIMAL(8,2). */
final class LevelDollarsHoldBigNumbersTest extends AgencyRegressionTestCase
{
    public function test_a_level_holds_a_billion_dollars_to_the_cent(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('targets') || ! Schema::hasTable('target_generations')) {
            $this->markTestSkipped('needs the MySQL targets tables');
        }
        $type = DB::selectOne("SELECT COLUMN_TYPE t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'targets' AND COLUMN_NAME = 'usd'")->t;
        $this->assertSame('decimal(12,2)', strtolower((string) $type));

        $generation = TargetGeneration::startNew([[
            'diamonds' => 100_000_000_000, 'usd' => '1234567890.12', 'host_usd' => 100, 'agency_usd' => 10, 'bd_usd' => 0, 'hours' => 0, 'days' => 0,
        ]], Carbon::create(2020, 1, 1));

        $level = Target::where('generation_id', $generation->id)->firstOrFail();
        $this->assertSame('1234567890.12', (string) DB::table('targets')->where('id', $level->id)->value('usd'));
        $this->assertSame(100_000_000_000, (int) $level->diamonds);
    }
}
