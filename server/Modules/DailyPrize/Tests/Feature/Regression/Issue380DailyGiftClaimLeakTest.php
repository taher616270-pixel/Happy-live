<?php

namespace Modules\DailyPrize\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\DailyPrize\Entities\DailyGiftCount;
use Modules\DailyPrize\Http\Controllers\Api\DailyGiftController;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#380: receive_daily_prize()'s transaction throws
 * nothing of its own, so a real database failure must not reach the client.
 *
 * No DatabaseTransactions: RENAME TABLE is DDL and implicitly commits, which
 * would corrupt a wrapping test transaction.
 */
class Issue380DailyGiftClaimLeakTest extends TestCase
{
    private ?User $user = null;

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($this->user) {
            DB::table('users')->where('id', $this->user->id)->delete();
        }
        parent::tearDown();
    }

    public function test_daily_gift_claim_hides_a_real_database_failure(): void
    {
        $this->user = User::factory()->create(['notification_id' => null]);
        $this->actingAs($this->user);

        $table = (new DailyGiftCount())->getTable();
        $tmp = $table . '_tmp_380b4';

        Log::spy();
        DB::statement("RENAME TABLE `{$table}` TO `{$tmp}`");
        try {
            $response = app(DailyGiftController::class)->receive_daily_prize();
        } finally {
            DB::statement("RENAME TABLE `{$tmp}` TO `{$table}`");
        }

        $body = $response->getContent();
        $this->assertStringNotContainsString($table, $body, 'the table name from the real QueryException must not reach the client');
        $this->assertStringNotContainsString('SQLSTATE', $body);
        $this->assertSame(400, $response->getStatusCode());
        $this->assertStringContainsString(
            json_encode(__('api_responses.something_went_wrong'), JSON_UNESCAPED_UNICODE),
            json_encode(json_decode($body, true), JSON_UNESCAPED_UNICODE)
        );
        Log::shouldHaveReceived('error')->atLeast()->once();
    }
}
