<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use App\Admin\Controllers\Concerns\CachesDashboardEndpoints;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Wallet\Tests\Support\NeedsOtherFeatures;
use Tests\TestCase;

/**
 * #510: a bundle part the account may not read is answered with ITS status (403), not a 500, and is not an error worth a log line -
 * a non-finance staffer opening the dashboard used to log an error every time. Anything else a part throws is still a 500 and logged.
 */
class DashboardBundleRefusedPartTest extends TestCase
{
    use NeedsOtherFeatures;

    private function host(string $portal = 'admin'): object
    {
        return new class($portal) extends Controller {
            use CachesDashboardEndpoints;

            public function __construct(private string $portal)
            {
            }

            protected function dashboardPortal(): string
            {
                return $this->portal;
            }

            protected function dashboardScopeBase(): array
            {
                return [1];
            }

            protected function authorizeDashboardAction(string $method): void
            {
                abort_if($method === 'financeCards', 403, 'no finance');
            }

            public function onlineStats(): JsonResponse
            {
                return response()->json(['online' => 7]);
            }

            public function financeCards(): JsonResponse
            {
                return response()->json(['secret' => 1]);
            }

            public function agencyStats(): JsonResponse
            {
                throw new \RuntimeException('a real failure');
            }

            public function getStatsData(): JsonResponse
            {
                abort(404, 'not there');
            }
        };
    }

    private function bundle(array $urls, string $portal = 'admin'): array
    {
        Cache::flush();
        $request = Request::create('/dash/statistics/bundle', 'GET', ['u' => $urls]);
        $outer = app('request');
        app()->instance('request', $request);

        try {
            return json_decode($this->host($portal)->dashboardBundle($request)->getContent(), true)['results'];
        } finally {
            app()->instance('request', $outer);
        }
    }

    public function test_a_refused_part_answers_403_and_logs_nothing_while_the_others_are_served(): void
    {
        Log::spy();

        $parts = $this->bundle(['/dash/statistics/users-online-stats', '/dash/dashboard/finance/cards', '/dash/statistics/stats-data']);

        $this->assertSame(200, $parts[0]['status']);
        $this->assertSame(7, $parts[0]['body']['online']);
        $this->assertSame(403, $parts[1]['status'], 'the part the account may not read answers 403, not 500');
        $this->assertNull($parts[1]['body'], 'and carries nothing of the refused endpoint');
        $this->assertSame(404, $parts[2]['status'], 'an HTTP exception answers its own status');

        Log::shouldNotHaveReceived('error');
    }

    /** the money card is the platform admin's: a bundle in another portal does not even route the URL, whatever the host would have answered */
    public function test_the_finance_part_is_not_routed_in_a_region_or_country_portal(): void
    {
        Log::spy();

        foreach (['region', 'country'] as $portal) {
            $parts = $this->bundle(['/dash/statistics/users-online-stats', '/dash/dashboard/finance/cards'], $portal);

            $this->assertSame(200, $parts[0]['status'], $portal);
            $this->assertSame(404, $parts[1]['status'], "the finance cards are not drawn in the {$portal} portal");
            $this->assertNull($parts[1]['body'], 'and nothing of them is carried');
        }
        Log::shouldNotHaveReceived('error');
    }

    public function test_any_other_failure_of_a_part_is_still_a_500_and_is_logged(): void
    {
        $this->needs([], ['dash/statistics/agency-stats', 'dash/statistics/users-online-stats']);
        Log::spy();

        $parts = $this->bundle(['/dash/statistics/agency-stats', '/dash/statistics/users-online-stats']);

        $this->assertSame(500, $parts[0]['status']);
        $this->assertSame(200, $parts[1]['status'], 'one failing part does not take the bundle down');
        Log::shouldHaveReceived('error')->once();
    }
}
