<?php

namespace Modules\Moment\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A moment is one of the places a gift is sent to: it says so itself, by the `gift_place.moment` call, and names the ledger column that holds its id.
 * The gifts know no moment: this call is all they have of it.
 */
class MomentIsAGiftPlaceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_moment_registers_itself_as_a_gift_place_with_its_ledger_column(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();

        $this->assertTrue(FeatureCalls::has('gift_place.moment'));
        $declared = FeatureCalls::call('gift_place.moment', null);
        $this->assertSame('moent_id', $declared['id_column']);
        foreach (['send_check', 'send_record', 'send_notify'] as $closure) {
            $this->assertInstanceOf(\Closure::class, $declared[$closure], "the moment can be sent to through the general send: {$closure}");
        }
        $this->assertSame('moment', FeatureCalls::registered()['gift_place.moment']);
    }

    public function test_the_moment_registers_itself_as_a_lucky_gift_place_that_knows_its_own_ids(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();

        $this->assertTrue(FeatureCalls::has('lucky_place.moment'));
        $exists = FeatureCalls::call('lucky_place.moment', null);
        $this->assertTrue($exists((int) DB::table('moment')->insertGetId(['user_id' => User::factory()->create()->id,'description' => 'x', 'created_at' => now(), 'updated_at' => now()])));
        $this->assertFalse($exists(2147483000));
    }
}
