<?php

namespace Modules\Gifts\Tests\Feature\Portal;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminPositions\Tests\Concerns\CharacterizesPortalScreens;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use Tests\TestCase;

/**
 * Owner, 11-12: a position portal (country, region, BD) shows nobody's money but its owner's. The gifts tab of a user profile printed the
 * account's totals of diamonds (received / sent) there; the admin panel keeps them. The rows of the tab stay: the page answers 200 and
 * the gifts are listed in every portal.
 */
class PortalGiftTabShowsNoTotalsTest extends TestCase
{
    use CharacterizesPortalScreens;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanWorld(array_values(array_filter(
            ['users', 'profiles', 'charges', 'gift_logs', 'user_coin_logs', 'user_target_earnings', 'users_joined_agencies', 'packs', 'users_vips', 'wares', 'users_wallets', 'wallet_logs', 'user_settings', 'families'],
            fn ($table) => Schema::hasTable($table)
        )));
        $slugs = ['browse-users', 'show-users'];
        $this->seedWorld(['country' => $slugs, 'sub_country' => $slugs, 'region' => $slugs]);

        // a fresh install has the gifts switch closed; the tab is the gifts feature's
        DB::table('app_features')->update(['status' => 1]);

        DB::table('agencies')->insert(['id' => 973601, 'name' => 'QA-PT-AGENCY', 'type' => 1, 'country_id' => self::COUNTRY_A, 'coins' => 0, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([973501 => 'A1', 973502 => 'A2'] as $id => $tag) {
            DB::table('users')->insert([
                'id' => $id, 'name' => 'QA-PT-USER-' . $tag, 'uid' => 960000000 + $id, 'country_id' => self::COUNTRY_A, 'coin_balance' => 0,
                'diamond_balance' => 0, 'email' => 'u-' . strtolower($tag) . '@example.test', 'phone' => '+9660' . $id, 'password' => bcrypt('x'), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $gift = fn (int $id, int $sender, int $receiver, string $price) => DB::table('gift_logs')->insert([
            'id' => $id, 'giftId' => 1, 'giftName' => 'g', LedgerNames::OWNER_COLUMN => $sender, 'giftNum' => 1, 'giftPrice' => $price, 'sender_id' => $sender, 'receiver_id' => $receiver,
            'agency_id' => 973601, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // A1 received 6601 + 5 = 6606 (a total no single row prints) and sent 4403 + 2 = 4405
        $gift(979801, 973502, 973501, '6601');
        $gift(979802, 973502, 973501, '5');
        $gift(979803, 973501, 973502, '4403');
        $gift(979804, 973501, 973502, '2');
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> kind, side, the total only a sum prints, the other party of the rows */
    public static function pages(): array
    {
        $cases = [];
        foreach (['country_a' => 'country', 'region' => 'region'] as $kind => $portal) {
            $cases["{$portal}: received"] = [$kind, 'receiver', '6,606', 'QA-PT-USER-A2'];
            $cases["{$portal}: sent"] = [$kind, 'sender', '4,405', 'QA-PT-USER-A2'];
        }

        return $cases;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_a_portal_shows_the_gifts_and_no_total_of_diamonds(string $kind, string $side, string $total, string $party): void
    {
        $prefix = $kind === 'region' ? '/region' : '/country';
        $text = $this->as($kind)->get($prefix . '/users/profile/973501?tab=gift-log&gift_type=' . $side)->assertOk()->getContent();

        $this->assertStringContainsString($party, $text, 'the tab still lists the gifts');
        $this->assertStringNotContainsString($total, $text, 'the account total is not shown to a portal');
        $this->assertStringNotContainsString(__('total diamonds received'), $text);
        $this->assertStringNotContainsString(__('total diamonds sent'), $text);
        $this->assertStringNotContainsString(__('total_diamonds_sent'), $text);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminPages')]
    public function test_the_admin_panel_keeps_the_totals(string $side, string $total): void
    {
        $text = $this->as('admin')->get('/admin/users/973501?tab=gift-log&gift_type=' . $side, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();

        $this->assertStringContainsString($total, $text);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function adminPages(): array
    {
        return ['received' => ['receiver', '6,606'], 'sent' => ['sender', '4,405']];
    }
}
