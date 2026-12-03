<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Wallet;

use Modules\VoiceRooms\Gifts\Http\Resources\AudioGiftsListResource;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use Modules\Mall\Models\Pack;
use Modules\PaymentGateways\Entities\PaymentCoin;
use App\Models\User;
use Modules\PaymentGateways\Support\EloquentCoinPackageCatalog;
use Modules\Wallet\Services\Charges\ColorNamePacks;
use App\Support\UserPayload;
use Modules\Mall\Services\EloquentWornItems;
use Modules\PaymentGateways\Support\CoinPackageCatalog;
use Modules\PaymentGateways\Support\NullCoinPackageCatalog;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\DiamondStatisticsSources;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * M1 (wave 6): the wallet/charge base asks the store (WornItems), the gifts ledger (GiftLedger, via DiamondReadService and
 * the statistics tabs), the events feature (EventRewardReports::userCoinReport) and the gateways (CoinPackageCatalog::titles)
 * through ports. What each real implementation answers equals what the base used to read itself; what the Null one answers is
 * "nothing", never an error.
 */
final class WalletLiveAndAudioTabsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // the gifts' own call that hands the ledger out (it answers only while the gifts switch is on, and a test database keeps most switches closed)
        // and the rooms' own statistics tabs: the same owners register freely again, no fakes, no flush
        // the call answers only while the gifts switch is on; a test database keeps it closed or left by another test, so it is opened here (through the model, which also drops the switch's memo)
        \App\Models\AppFeature::updateOrCreate(['slug' => 'gifts'], ['name' => 'gifts', 'status' => 1]);
        \Modules\Gifts\Providers\GiftsServiceProvider::registerFeatureCalls();
        \Modules\VoiceRooms\Gifts\Services\RoomDiamondStatistics::register();
    }

    // ---- WornItems / ColorNamePacks ------------------------------------

    private function pack(int $userId, int $type, int $used, int $expire): void
    {
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => $type, 'is_used' => $used, 'expire' => $expire,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }




    // ---- diamonds statistics tabs --------------------------------------

    public function test_the_live_and_audio_tabs_are_the_repository_pages_wrapped_in_the_same_resource(): void
    {
        [$receiver, $sender] = User::factory()->count(2)->create()->all();
        $gift = Gift::create(['name' => 'ds', 'e_name' => 'ds', 'price' => 10, 'type' => 1]);
        $rooms = [];
        foreach (['live', 'audio'] as $type) {
            $rooms[$type] = (int) DB::table('rooms')->insertGetId([
                'numid' => (string) random_int(100000, 999999) . random_int(10, 99), 'uid' => $sender->id, 'room_name' => 'DS-' . $type,
                'type' => $type, 'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach ([['live', 10, '2026-03-01 08:00:00'], ['live', 20, '2026-03-05 08:00:00'], ['audio', 30, '2026-03-06 08:00:00'], ['live', 40, '2026-04-01 08:00:00']] as [$type, $price, $at]) {
            GiftLog::create([
                'giftId' => $gift->id, 'giftName' => 'ds', 'giftNum' => 1, 'giftPrice' => $price, 'sender_id' => $sender->id, 'receiver_id' => $receiver->id,
                LedgerNames::OWNER_COLUMN => 900, LedgerNames::PLACE_COLUMN => $rooms[$type], 'agency_id' => null, 'app_profit_coins' => 0,
                'created_at' => $at, 'updated_at' => $at,
            ]);
        }
        foreach ([[1, 'live'], [2, 'audio']] as [$tab, $method]) {
            foreach ([[null, null], ['2026-03-01', '2026-03-31'], ['2026-03-01', null]] as [$from, $to]) {
                $old = \Modules\VoiceRooms\Tests\Support\LegacyGiftReceiveLists::{$method}($receiver->id, $from, $to, 10, 1);
                // the tabs are the sources the features register with the wallet (WalletService::diamondsStatistic is gone; the route reads this)
                $new = DiamondStatisticsSources::page((string) $tab, $receiver->id, $from, $to, 10, 1);

                $this->assertSame((int) $old->sum('total'), (int) $new['total'], "tab {$tab} total {$from}..{$to}");
                $this->assertSame(
                    AudioGiftsListResource::collection($old)->toResponse(request())->getContent(),
                    $new['list']->toResponse(request())->getContent(),
                    "tab {$tab} page {$from}..{$to}"
                );
            }
        }

        $unknown = DiamondStatisticsSources::page('9', $receiver->id, null, null, 10, 1);
        $this->assertSame(0, $unknown['total']);
        $this->assertSame('{"data":[]}', $unknown['list']->toResponse(request())->getContent());
    }

    // ---- event coins ----------------------------------------------------



    // ---- gateway titles -------------------------------------------------

}
