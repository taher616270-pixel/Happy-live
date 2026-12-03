<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Support\Account\AccountForfeitRefused;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Support\CoinRate;
use Tests\TestCase;

/**
 * Owner decision 2026-11-13: an account that is deleted gives what it held to the app, and the line says so. The settler of the charge agency
 * (ChargeAgencyAccountSettler) is registered on the base port, but nothing asked it when the agency model itself was deleted: ShippingAgency::delete()
 * left coins = 900 and no ledger line. These tests delete the MODEL, from no screen, against the wallet's real ledger.
 */
final class ChargeAgencyDeleteSettlesItsCoinsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('agencies') || ! Schema::hasColumn('agencies', 'pending_coins') || ! Schema::hasTable(CoinLedger::TABLE)) {
            $this->markTestSkipped('needs the payment gateways and the wallet installed.');
        }
        (new CoinRate())->change(10000, '10000', 1);
    }

    private function agency(int $coins, int $pending = 0): ShippingAgency
    {
        $owner = (int) DB::table('users')->insertGetId(['name' => 'dl-' . uniqid(), 'uid' => 'DL' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $id = (int) DB::table('agencies')->insertGetId(['name' => 'QA-DL-' . uniqid(), 'app_owner_id' => $owner, 'type' => 2, 'is_frozen' => 0, 'coins' => $coins, 'pending_coins' => $pending, 'created_at' => now(), 'updated_at' => now()]);

        return ShippingAgency::query()->findOrFail($id);
    }

    /** @return list<object> */
    private function lines(int $agency): array
    {
        return DB::table(CoinLedger::TABLE)->where('class', 'burn_forfeit')->where('leg_no', 1)->where('account_kind', 'agency')->where('account_ref', (string) $agency)->get()->all();
    }

    public function test_deleting_the_model_records_its_coins_as_the_apps_profit_and_zeroes_them(): void
    {
        $agency = $this->agency(900);

        $agency->delete();

        $row = DB::table('agencies')->where('id', $agency->id)->first(['coins', 'pending_coins', 'deleted_at']);
        $this->assertSame([0, 0], [(int) $row->coins, (int) $row->pending_coins], 'the balance is zero');
        $this->assertNotNull($row->deleted_at, 'the agency is deleted');
        $lines = $this->lines($agency->id);
        $this->assertCount(1, $lines, 'one profit line');
        $this->assertSame(-900, (int) $lines[0]->amount, 'the whole balance, exactly');
    }

    public function test_the_second_delete_of_the_same_agency_is_the_same_line(): void
    {
        $agency = $this->agency(900);
        $agency->delete();

        // the agency is deleted for good after it was deleted softly: it holds nothing now, so there is nothing more to record
        ShippingAgency::withTrashed()->findOrFail($agency->id)->forceDelete();

        $this->assertCount(1, $this->lines($agency->id), 'not a second line');
        $this->assertSame(-900, (int) $this->lines($agency->id)[0]->amount);
        $this->assertFalse(DB::table('agencies')->where('id', $agency->id)->exists(), 'the row is gone');
        // NOT tested on purpose: coins put back on a deleted agency and a delete again. The round of an agency is fixed at 1 (see the CHANGELOG), so those coins would meet the
        // first line's key and vanish with no line of their own; a restore that is added later must take a new round first (open issue).
    }

    public function test_an_agency_with_a_withdrawal_not_yet_decided_cannot_be_deleted_and_nothing_changes(): void
    {
        $agency = $this->agency(5000, 1200);

        try {
            $agency->delete();
            $this->fail('the delete must be refused');
        } catch (AccountForfeitRefused $e) {
            $this->assertStringContainsString('1,200', $e->getMessage(), 'the message names the amount');
        }

        $row = DB::table('agencies')->where('id', $agency->id)->first(['coins', 'pending_coins', 'deleted_at']);
        $this->assertSame([5000, 1200], [(int) $row->coins, (int) $row->pending_coins]);
        $this->assertNull($row->deleted_at, 'the agency is still there');
        $this->assertSame([], $this->lines($agency->id));
    }

    public function test_the_owner_of_a_live_charge_agency_cannot_be_deleted_as_a_user(): void
    {
        $agency = $this->agency(0);

        try {
            app(\App\Support\Account\AccountForfeiters::class)->run('user', (int) $agency->app_owner_id);
            $this->fail('the delete of the owner must be refused');
        } catch (AccountForfeitRefused) {
        }

        $agency->delete();
        app(\App\Support\Account\AccountForfeiters::class)->run('user', (int) $agency->app_owner_id);
        $this->addToAssertionCount(1);
    }
}
