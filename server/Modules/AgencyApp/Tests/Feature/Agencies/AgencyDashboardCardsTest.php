<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Admin\Support\DashboardCardScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Services\AgencyDashboardCards;
use Tests\TestCase;

/** The owner's agencies card keeps its old "today" (from midnight, no upper bound); the portals' keep the one-day window. */
final class AgencyDashboardCardsTest extends TestCase
{
    use DatabaseTransactions;

    private int $country;

    protected function setUp(): void
    {
        parent::setUp();
        $this->country = (int) \Illuminate\Support\Facades\DB::table('countries')->insertGetId(['name' => 'QA-' . uniqid(), 'e_name' => 'QA-EN-' . uniqid(), 'status' => '1', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function today(string $portal): int
    {
        $scope = new DashboardCardScope(fn ($q, ?string $c) => $q->where($c ?? 'country_id', $this->country), $portal);

        return AgencyDashboardCards::getStats(Request::create('/x'), $scope)->getData(true)['newAgenciesToday'];
    }

    public function test_new_agencies_today_differs_between_the_owner_and_the_portals_only_by_the_upper_bound(): void
    {
        foreach ([now(), now()->addDays(2)] as $at) {
            $a = new Agency();
            $a->forceFill(['name' => 'A' . uniqid(), 'country_id' => $this->country, 'type' => 1, 'created_at' => $at, 'updated_at' => $at])->saveQuietly();
        }

        $this->assertSame(2, $this->today('admin'));
        $this->assertSame(1, $this->today('country'));
        $this->assertSame(1, $this->today('region'));
    }
}
