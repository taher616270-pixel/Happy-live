<?php

namespace Modules\Family\Tests\Feature\Regression;

use App\Models\Config;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Family\Services\FamilyService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Creating a family, killed after the family row and before the membership, leaves no family and no charge. The
 * seam kills the request immediately BEFORE the first statement that holds the needle,
 * one-shot, so everything ahead of it has already run, which is the shape of a real mid-flight death.
 */
class FamilyCreateIsOneTransactionTest extends RegressionTestCase
{
    private bool $trapFired = false;

    private function dieBefore(string $sqlNeedle): void
    {
        $this->trapFired = false;

        DB::connection()->beforeExecuting(function ($query) use ($sqlNeedle) {
            if (!$this->trapFired && str_contains($query, $sqlNeedle)) {
                $this->trapFired = true;

                throw new \RuntimeException('QA: the request died immediately before: ' . $sqlNeedle);
            }
        });
    }

    public function test_a_family_create_that_dies_midway_leaves_no_family_and_no_charge(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 100000, 'family_id' => null]);
        Config::query()->updateOrCreate(['name' => 'family_price'], ['value' => '30000']);
        Cache::forget('all_configs');

        $this->dieBefore('insert into `family_user`');

        $died = null;
        try {
            $request = Request::create('/', 'POST', ['name' => 'QA-TXN-FAMILY', 'introduce' => 'x', 'notice' => 'y']);
            $request->setUserResolver(fn () => $buyer);
            app(FamilyService::class)->create($buyer, $request, 30000);
        } catch (\Throwable $e) {
            $died = $e;
        }

        $this->assertNotNull($died, 'The create must fail for this test to mean anything.');
        $this->assertTrue($this->trapFired, 'The seam never fired: the call returned before the membership insert, so nothing was proved.');
        $this->assertSame(0, (int) DB::table('families')->where('user_id', $buyer->id)->count(), 'a families row survived with no membership behind it');
        $this->assertSame(100000, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
        $this->assertSame(0, (int) DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
    }
}
