<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use Modules\Gifts\Support\GiftSummaryTabs;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

class AdamGsPageKeyTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    private const TAB = 'test_place';

    /** @var array<int, string> the names of the test places, by id (a place of the test's own, not a table) */
    private array $names = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cache::put('host_agency', 1);
        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'adam-gs-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'ADAM', 'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');

        GiftSummaryTabs::register(self::TAB, 'test', [
            'label' => fn (): string => 'Test places',
            'order' => 5,
            'model' => fn ($query) => $query->select(LedgerNames::PLACE_COLUMN, DB::raw('SUM(giftPrice) as total'))
                ->whereIn(LedgerNames::PLACE_COLUMN, array_keys($this->names))
                ->groupBy(LedgerNames::PLACE_COLUMN)
                ->orderBy(LedgerNames::PLACE_COLUMN),
            'card' => fn ($row): string => GiftSummaryTabs::entityDisplay($row->{LedgerNames::PLACE_COLUMN}, $this->names[$row->{LedgerNames::PLACE_COLUMN}] ?? '', null, 'icon-agency.jpg', '#'),
        ]);
    }

    protected function tearDown(): void
    {
        GiftSummaryTabs::forget(self::TAB);
        parent::tearDown();
    }

    public function test_page_two_is_never_answered_with_page_one_from_the_cache(): void
    {
        $base = random_int(800_000_000, 899_000_000);
        for ($i = 1; $i <= 12; $i++) {
            $this->names[$base + $i] = sprintf('PAGEKEY-PLACE-%02d', $i);
            $this->fillRow('gift_logs', [LedgerNames::PLACE_COLUMN => $base + $i, 'giftPrice' => 1000 - $i * 10]);
        }

        $one = $this->get('/admin/gift-summary?filter=' . self::TAB . '&per_page=5&page=1')->assertOk()->getContent();
        $two = $this->get('/admin/gift-summary?filter=' . self::TAB . '&per_page=5&page=2')->assertOk()->getContent();

        $this->assertStringContainsString('PAGEKEY-PLACE-01', $one);
        $this->assertStringNotContainsString('PAGEKEY-PLACE-06', $one);
        $this->assertStringContainsString('PAGEKEY-PLACE-06', $two, 'page 2 must show the places ranked 6-10, not page 1 again');
        $this->assertStringNotContainsString('PAGEKEY-PLACE-01', $two);
    }
}
