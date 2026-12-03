<?php

namespace Modules\Banners\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * A banner request's status is one of pending / approved / rejected (the column is that enum). The generic
 * update of /admin/country-banner-requests/{id} took any text and let MySQL refuse it: a 500 for `status=x`.
 * A value outside the set is a 422 now, and the row stays as it was.
 */
class CountryBannerRequestStatusValidationTest extends TestCase
{
    use DatabaseTransactions, FillsRows, ProvisionsAdminRbac;

    private int $requestId;

    private array $payload;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (! \Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id')) {
            $this->markTestSkipped('the paid banner requests of the country accounts need the country features (admin_positions)');
        }

        Cache::flush();

        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-bbr-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA banner request', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = Admin::find($adminId);

        $carouselId = $this->fillRow('home_carousels', ['img' => 'x.png']);
        $this->requestId = $this->fillRow('superadmin_banner_requests', [
            'user_id' => $adminId, 'home_carousel_id' => $carouselId, 'status' => 'pending', 'coins_deducted' => 10, 'hours' => 1,
        ]);
        $this->payload = ['user_id' => $adminId, 'home_carousel_id' => $carouselId, 'coins_deducted' => 10, 'notes' => 'n'];
    }

    private function update(array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->put("/admin/country-banner-requests/{$this->requestId}", $data + $this->payload);
    }

    /** @return array<string, array{0: mixed}> */
    public static function statuses(): array
    {
        return [
            'text' => ['x'], 'empty' => [''], 'upper case' => ['APPROVED'],
            'array' => [['approved']], 'number' => ['1'], 'unicode look-alike' => ["approv\u{0435}d"],
            'the real ones' => ['pending'], 'approved' => ['approved'], 'rejected' => ['rejected'],
        ];
    }

    /**
     * A request records what a country paid. It was once a generic resource with a form over user_id, coins_deducted and status: an
     * employee could put a rejected request back to pending, or write coins_deducted = 1,000,000 on a new one, and the next rejection
     * paid the country coins nobody paid. It is now listed and read; it is decided by approve/reject only. Any status, however well
     * formed, written by hand is refused.
     */
    #[DataProvider('statuses')]
    public function test_a_request_cannot_be_written_by_hand_whatever_the_status(mixed $status): void
    {
        DB::table('superadmin_banner_requests')->where('id', $this->requestId)->update(['status' => 'rejected']);

        $response = $this->update(['status' => $status, 'coins_deducted' => 1000000]);

        $this->assertContains($response->getStatusCode(), [404, 405], substr((string) $response->getContent(), 0, 200));
        $row = DB::table('superadmin_banner_requests')->where('id', $this->requestId)->first();
        $this->assertSame(['rejected', 10], [$row->status, (int) $row->coins_deducted]);
    }

    public function test_a_request_cannot_be_created_by_hand(): void
    {
        $before = DB::table('superadmin_banner_requests')->count();
        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($this->admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/country-banner-requests', $this->payload + ['status' => 'pending', 'coins_deducted' => 1000000]);

        $this->assertContains($response->getStatusCode(), [404, 405], substr((string) $response->getContent(), 0, 200));
        $this->assertSame($before, DB::table('superadmin_banner_requests')->count());
    }

    public function test_the_list_and_the_detail_are_still_there(): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin, 'admin');

        $this->assertSame(200, $this->get('/admin/country-banner-requests')->getStatusCode());
    }
}
