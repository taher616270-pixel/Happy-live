<?php

namespace Modules\Gifts\Tests\Feature\Portal;

use Modules\Gifts\Support\ProfileGiftTab;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminPositions\Tests\Concerns\CharacterizesPortalScreens;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * #503, sister: the "gift-log" tab of a user profile listed EVERY gift of the platform for any `gift_type` other than receiver/sender
 * (`?tab=gift-log&gift_type=zzz`, empty, an array), and with a foreign `agency_id` it listed that agency's gifts - a foreign gift priced
 * 7777 reached the country and region portals. Pinned on both portals and the admin panel's copy: whatever the parameters say, the tab shows
 * only the profile subject's own gifts (received or sent), `agency_id` can only narrow them, and a foreign agency shows nothing.
 */
class ProfileGiftTabScopeTest extends TestCase
{
    use CharacterizesPortalScreens;
    use DatabaseTransactions;

    /** price => what it is: 6601 A1 received, 6602 A1 sent, 6603/6604 other users of the country, 7777/7778 a foreign country's gifts */
    private const ALL = ['6601', '6602', '6603', '6604', '7777', '7778'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanWorld(array_values(array_filter(
            ['users', 'profiles', 'charges', 'gift_logs', 'user_coin_logs', 'user_target_earnings', 'users_joined_agencies', 'packs', 'users_vips', 'wares', 'users_wallets', 'wallet_logs', 'user_settings', 'families'],
            fn ($table) => Schema::hasTable($table)
        )));
        $slugs = ['browse-users', 'show-users'];
        $this->seedWorld(['country' => $slugs, 'sub_country' => $slugs, 'region' => $slugs]);

        foreach ([973601 => ['A', self::COUNTRY_A], 973602 => ['B', self::COUNTRY_B]] as $id => [$tag, $country]) {
            DB::table('agencies')->insert(['id' => $id, 'name' => 'QA-PS-AGENCY-' . $tag, 'type' => 1, 'country_id' => $country, 'coins' => 0, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([973501 => ['A1', self::COUNTRY_A], 973502 => ['A2', self::COUNTRY_A], 973503 => ['A3', self::COUNTRY_A], 973504 => ['B1', self::COUNTRY_B], 973505 => ['B2', self::COUNTRY_B]] as $id => [$tag, $country]) {
            DB::table('users')->insert([
                'id' => $id, 'name' => 'QA-PS-USER-' . $tag, 'uid' => 960000000 + $id, 'country_id' => $country, 'coin_balance' => 0,
                'diamond_balance' => 0, 'email' => 'u-' . strtolower($tag) . '@example.test', 'phone' => '+9660' . $id, 'password' => bcrypt('x'), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $gift = fn (int $id, int $sender, int $receiver, string $price, int $agency) => DB::table('gift_logs')->insert([
            'id' => $id, 'giftId' => 1, 'giftName' => 'g', LedgerNames::OWNER_COLUMN => $sender, 'giftNum' => 1, 'giftPrice' => $price, 'sender_id' => $sender, 'receiver_id' => $receiver,
            'agency_id' => $agency, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $gift(979801, 973502, 973501, '6601', 973601); // A1 received
        $gift(979802, 973501, 973503, '6602', 973601); // A1 sent
        $gift(979803, 973502, 973503, '6603', 973601); // other users of country A
        $gift(979804, 973503, 973502, '6604', 973601);
        $gift(979805, 973504, 973505, '7777', 973602); // another country's
        $gift(979806, 973505, 973504, '7778', 973602);
    }

    /** @return array<string, array{0: string, 1: string, 2: list<string>}> kind, query, the prices the tab must show (and no other) */
    public static function requests(): array
    {
        $received = ['6601'];
        $sent = ['6602'];
        $cases = [];

        foreach (['country_a' => 'country', 'region' => 'region', 'admin' => 'admin'] as $kind => $portal) {
            $cases["{$portal}: unknown gift_type"] = [$kind, 'tab=gift-log&gift_type=zzz', $received];
            $cases["{$portal}: empty gift_type"] = [$kind, 'tab=gift-log&gift_type=', $received];
            $cases["{$portal}: array gift_type"] = [$kind, 'tab=gift-log&gift_type[]=sender', $received];
            $cases["{$portal}: no gift_type"] = [$kind, 'tab=gift-log', $received];
            $cases["{$portal}: receiver"] = [$kind, 'tab=gift-log&gift_type=receiver', $received];
            $cases["{$portal}: sender"] = [$kind, 'tab=gift-log&gift_type=sender', $sent];
            $cases["{$portal}: unknown gift_type with a foreign agency"] = [$kind, 'tab=gift-log&gift_type=zzz&agency_id=973602', []];
            $cases["{$portal}: receiver with a foreign agency"] = [$kind, 'tab=gift-log&gift_type=receiver&agency_id=973602', []];
            $cases["{$portal}: sender with a foreign agency"] = [$kind, 'tab=gift-log&gift_type=sender&agency_id=973602', []];
            $cases["{$portal}: own agency narrows to the own rows"] = [$kind, 'tab=gift-log&gift_type=sender&agency_id=973601', $sent];
            $cases["{$portal}: text agency_id is no filter"] = [$kind, 'tab=gift-log&agency_id=abc', $received];
        }

        return $cases;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('requests')]
    public function test_the_gift_tab_shows_only_the_subjects_own_gifts(string $kind, string $query, array $shown): void
    {
        $prefix = ['country_a' => '/country', 'region' => '/region', 'admin' => '/admin'][$kind];
        $path = $kind === 'admin' ? '/users/973501' : '/users/profile/973501';
        // the admin panel loads a profile tab by ajax and answers the tab alone
        $headers = $kind === 'admin' ? ['X-Requested-With' => 'XMLHttpRequest'] : [];
        $response = $this->as($kind)->get($prefix . $path . '?' . $query, $headers);

        $response->assertOk();
        $text = strip_tags((string) $response->getContent());
        $found = array_values(array_filter(self::ALL, fn (string $price) => preg_match('/(?<![\d,.])' . substr($price, 0, 1) . ',?' . substr($price, 1) . '(?![\d,])/', $text) === 1));
        sort($found);

        $this->assertSame($shown, $found, 'the tab lists exactly the subject\'s gifts of that side');
        $this->assertStringNotContainsString('7777', $text, 'a foreign gift never reaches the page');
    }

    /** the gifts feature's 'portal.gifts' loader (P9): the total is the SUM of giftPrice of the rows the filters keep, and the pager is gift_page */
    public function test_the_portal_gifts_loader_totals_the_filtered_prices_and_pages_by_gift_page(): void
    {
        // 12 more gifts received by A1 in the own agency: price 10 each, but giftNum 3 (the total is the price, not the count)
        for ($i = 0; $i < 12; $i++) {
            DB::table('gift_logs')->insert([
                'id' => 979900 + $i, 'giftId' => 1, 'giftName' => 'g', LedgerNames::OWNER_COLUMN => 973502, 'giftNum' => 3, 'giftPrice' => '10', 'sender_id' => 973502, 'receiver_id' => 973501,
                'agency_id' => 973601, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $user = \App\Models\User::findOrFail(973501);
        $load = function (string $query) use ($user): array {
            $request = Request::create('/x?' . $query);
            $this->app->instance('request', $request);

            return \App\Admin\Support\ProfileTabData::load('portal.gifts', $user, $request);
        };

        $received = $load('gift_type=receiver');
        $this->assertSame('receiver', $received['giftType']);
        $this->assertEquals(6601 + 12 * 10, $received['diamonds'], 'SUM(giftPrice) of the receiver rows, not of giftNum');
        $this->assertSame(13, $received['giftSLogs']->total());
        $this->assertSame(10, $received['giftSLogs']->perPage());

        $this->assertEquals(6602, $load('gift_type=sender')['diamonds'], 'the sender side totals its own rows');
        $this->assertEquals(6601 + 12 * 10, $load('gift_type=receiver&agency_id=973601')['diamonds'], 'the own agency keeps them');
        $this->assertNull($load('gift_type=receiver&agency_id=973602')['diamonds'], 'a foreign agency totals nothing');
        $this->assertSame(0, $load('gift_type=receiver&agency_id=973602')['giftSLogs']->total());

        $this->assertStringContainsString('gift_page=2', (string) $received['giftSLogs']->url(2), 'the pager of this tab is gift_page');
        $second = $load('gift_type=receiver&gift_page=2');
        $this->assertSame(2, $second['giftSLogs']->currentPage());
        $this->assertCount(3, $second['giftSLogs']->items());
    }

    public function test_the_sides_resolve_and_everything_else_is_the_receiver(): void
    {
        $side = function (string $query): string {
            $this->app->instance('request', Request::create('/x?' . $query));

            return ProfileGiftTab::side();
        };

        $this->assertSame('sender', $side('gift_type=sender'));
        $this->assertSame('receiver', $side('gift_type=receiver'));
        foreach (['', 'gift_type=zzz', 'gift_type=', 'gift_type[]=sender', 'gift_type=SENDER', 'type=sender'] as $query) {
            $this->assertSame('receiver', $side($query), $query);
        }
    }

    public function test_agency_id_is_a_whole_number_or_no_filter(): void
    {
        $agency = function (string $query): ?int {
            $this->app->instance('request', Request::create('/x?' . $query));

            return ProfileGiftTab::agencyId();
        };

        $this->assertSame(973601, $agency('agency_id=973601'));
        $this->assertSame(0, $agency('agency_id=0'));
        foreach (['', 'agency_id=', 'agency_id=abc', 'agency_id=1.5', 'agency_id=-1', 'agency_id[]=1', 'agency_id=1%20OR%201=1', 'agency_id=' . str_repeat('9', 40)] as $query) {
            $this->assertNull($agency($query), $query);
        }
    }

    public function test_the_query_is_always_scoped_to_the_subject(): void
    {
        foreach ([ProfileGiftTab::RECEIVER, ProfileGiftTab::SENDER, 'whatever'] as $side) {
            $this->assertStringContainsString($side === ProfileGiftTab::SENDER ? 'sender_id' : 'receiver_id', ProfileGiftTab::query(973501, $side)->toSql(), $side);
        }
        $this->assertSame([979801], ProfileGiftTab::query(973501, 'whatever')->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([979802], ProfileGiftTab::query(973501, 'sender')->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_no_profile_controller_carries_its_own_unscoped_gift_query(): void
    {
        foreach ([
            'Modules/Gifts/Providers/GiftsServiceProvider.php' /* the gifts tab data of the country, region and BD users screens (one class, #500, #447 P7): the gifts feature's 'portal.gifts' loader (P9) */,
            'Modules/Gifts/Services/GiftLogTab.php' /* the admin profile's gifts tab, registered by the gifts feature (GX1 #1228) */,
        ] as $file) {
            $source = (string) file_get_contents(base_path($file));

            $this->assertStringNotContainsString("when(\$giftType == 'receiver'", $source, "{$file}: a `when` per side is the shape that leaked");
            $this->assertStringNotContainsString("when(\$giftType === 'receiver'", $source, $file);
            $this->assertStringContainsString('ProfileGiftTab::query(', $source, $file);
        }

        // and the portal screen itself reads no gift row any more: it asks the loader (ProfileTabData 'portal.gifts')
        $screen = (string) file_get_contents(base_path('app/Admin/Controllers/Screens/PortalUsersController.php'));
        $this->assertStringNotContainsString('ProfileGiftTab', $screen);
        // the screen no longer names the loader either: the gifts tab (registered by the gifts feature for the portal surfaces) asks for it itself
        $this->assertStringNotContainsString("'portal.gifts'", $screen);
        $this->assertStringContainsString("ProfileTabData::load('portal.gifts'", (string) file_get_contents(base_path('Modules/Gifts/Providers/GiftsServiceProvider.php')));
    }
}
