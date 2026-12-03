<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Modules\Gifts\Services\GiftProfitSources;
use Modules\LuckyGifts\Services\LuckyGiftProfitSources;
use Modules\Wallet\Support\ProfitSources\ProfitSources;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/** GX2: the gifts feature hands the base's profit log its two tables: gift_logs (by sender) and f_lucky__rounds (the app's cut of each lucky round). */
final class GiftProfitSourcesTest extends TestCase
{
    use DatabaseTransactions;

    /** a lucky round whose app cut is $appCut (the columns a round must have, with nothing else in them) */
    private function round(int $userId, int $giftId, int $appCut, string $at): void
    {
        DB::table('f_lucky__rounds')->insert([
            'user_id' => $userId, 'request_nonce' => uniqid('gx2-', true), 'odds_version_id' => 1, 'gift_id' => $giftId, 'hits' => 1, 'unit_bet' => 10,
            'bet_total' => 10, 'win_total' => 1, 'app_cut' => $appCut, 'host_cut' => 0, 'pool_before' => 0, 'pool_after' => 0,
            'seed_hash' => str_repeat('a', 32), 'outcomes' => chr(0), 'created_at' => $at,
        ]);
    }

    public function test_the_provider_registers_both_tables(): void
    {
        $tables = array_map(fn ($s) => $s->table(), app(ProfitSources::class)->all());

        $this->assertContains('gift_logs', $tables);
        $this->assertContains('f_lucky__rounds', $tables);
    }

    public function test_the_gift_log_source_books_by_sender_and_names_the_gift(): void
    {
        $sender = User::factory()->create();
        $receiver = User::factory()->create();
        $gift = Gift::create(['name' => 'rose-gx2', 'e_name' => 'rose-gx2', 'price' => 10, 'type' => 1]);
        DB::table('gift_logs')->insert([
            'giftId' => $gift->id, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => 10, 'sender_id' => $sender->id, 'receiver_id' => $receiver->id,
            LedgerNames::OWNER_COLUMN => 0, 'app_profit_coins' => 3, 'created_at' => '2026-02-01 00:00:00', 'updated_at' => now(),
        ]);
        DB::table('gift_logs')->insert([
            'giftId' => $gift->id, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => 10, 'sender_id' => $sender->id, 'receiver_id' => $receiver->id,
            LedgerNames::OWNER_COLUMN => 0, 'app_profit_coins' => 0, 'created_at' => '2026-02-01 00:00:00', 'updated_at' => now(),
        ]);
        $source = GiftProfitSources::giftLogs();

        $rows = collect($source->rows(null, null))->where('user_id', $sender->id)->values();

        $this->assertCount(1, $rows, 'a row with no app profit is not a profit row');
        $this->assertSame('rose-gx2', $rows[0]->itemName);
        $this->assertEquals(3, $rows[0]->app_profit_coins);
        $this->assertSame(['sender_id', 'gift', 'gift_logs'], [$source->userColumn(), $source->type(), $source->subType()]);
    }

    public function test_the_lucky_source_books_by_user_and_the_range_filters(): void
    {
        $user = User::factory()->create();
        $gift = Gift::create(['name' => 'lucky-gx2', 'e_name' => 'lucky-gx2', 'price' => 10, 'type' => 6]);
        foreach (['2026-01-01 00:00:00', '2026-03-01 00:00:00'] as $at) {
            $this->round($user->id, $gift->id, 10, $at);
        }
        $source = LuckyGiftProfitSources::source();

        $all = collect($source->rows(null, null))->where('user_id', $user->id);
        $inRange = collect($source->rows(now()->setDate(2026, 2, 1)->startOfDay(), null))->where('user_id', $user->id);

        $this->assertCount(2, $all);
        $this->assertCount(1, $inRange);
        $this->assertSame('lucky-gx2', $all->first()->itemName);
        $this->assertSame(['user_id', 'lucky', 'f_lucky__rounds'], [$source->userColumn(), $source->type(), $source->subType()]);
    }

    public function test_the_range_includes_both_of_its_ends(): void
    {
        $user = User::factory()->create();
        $gift = Gift::create(['name' => 'edge-gx2', 'e_name' => 'edge-gx2', 'price' => 10, 'type' => 6]);
        foreach (['2026-04-01 00:00:00', '2026-04-02 00:00:00', '2026-04-03 00:00:00', '2026-04-04 00:00:00'] as $i => $at) {
            $this->round($user->id, $gift->id, $i + 1, $at);
        }

        $rows = collect(LuckyGiftProfitSources::source()->rows(Carbon::parse('2026-04-02 00:00:00'), Carbon::parse('2026-04-03 00:00:00')))
            ->where('user_id', $user->id);

        $this->assertEquals([2, 3], $rows->pluck('app_profit_coins')->sort()->values()->map(fn ($v) => (int) $v)->all(), 'both ends are inside');
    }
}
