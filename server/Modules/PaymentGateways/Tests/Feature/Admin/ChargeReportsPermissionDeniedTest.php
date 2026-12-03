<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use Tests\TestCase;

/**
 * meow-live-backend#455: the charge reports (user, region, country, and the country aggregate)
 * are shown to whoever holds `browse-charger-reports` and to no one else.
 *
 * The account under test holds ONE unrelated permission, `browse-users`, whose http_path is empty - which is how
 * practically every permission row is seeded. That is enough to get past the route-level admin.permission check
 * (it falls back to "does the actor hold ANY permission with an empty http_path") and past AdminRbacGuard (a GET
 * is not a write). So the only thing between this account and the charge rows is the controller's own
 * Permission::check('browse-charger-reports') in MainController::index, reached through ChargeReportTrait::index.
 * An account with no role at all would be refused earlier, by the guard, and would prove nothing about that gate.
 *
 * The panel answers a refusal with exit() (Pjax::respond), which would end phpunit itself, so each page is asked
 * for in its own PHP process (Modules/PaymentGateways/Tests/Support/Scripts/charge_report_denied_probe.php) and what that process printed is
 * read here. Nothing is trusted to the absence of a grid: the refusal text must be there, and no charge table. A
 * control with the right permission proves the same probe does serve the page.
 */
class ChargeReportsPermissionDeniedTest extends TestCase
{
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;

    // the probe is another PHP process: it commits its admin account and the operation_log / ips rows of its request
    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    private function probe(string $uri, array $env = []): array
    {
        $process = proc_open(
            [PHP_BINARY, base_path('Modules/PaymentGateways/Tests/Support/Scripts/charge_report_denied_probe.php'), $uri],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            base_path(),
            array_merge(getenv(), $env)
        );
        $this->assertIsResource($process, 'could not start the probe process');

        $stdout = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $start = strrpos($stdout, '{"uri"');
        $this->assertNotFalse($start, "the probe printed no result for {$uri}: " . substr($stdout, 0, 300));

        $result = json_decode(substr($stdout, $start), true);

        // the region and country charge reports are routed by the positions feature: on a server without it they are an ordinary 404, and what is
        // being judged here (the refusal of an export, the permission gate) does not exist there
        if (($result['status'] ?? null) === 404 && ! \Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id')) {
            $this->markTestSkipped("{$uri} is routed by the admin_positions feature, which is not installed here: feature:install admin_positions");
        }

        return $result;
    }

    public static function reportUris(): array
    {
        return [
            'user report' => ['/admin/user-charges-report/{user}'],
            'region report' => ['/admin/region-charges-report/{region}'],
            'country report' => ['/admin/country-charges-report/{country}'],
            'country aggregate' => ['/admin/country-charges-reports'],
        ];
    }

    /** @dataProvider reportUris */
    public function test_an_admin_holding_only_an_unrelated_permission_is_refused_by_the_controller_gate(string $uri): void
    {
        $result = $this->probe($uri, ['PROBE_PERMISSION' => 'browse-users']);

        $this->assertFalse($result['finished'], "{$uri}: the request returned normally - the refusal is an exit(), so the page was served");
        $this->assertStringContainsString('Permission denied', $result['printed'], "{$uri}: no refusal was printed");
        $this->assertStringNotContainsString('<table class="table table-hover grid-table', $result['printed'], "{$uri}: a charge grid was printed to an account with no charge permission");
    }

    /** @dataProvider reportUris */
    public function test_the_same_probe_serves_the_page_to_an_account_that_holds_the_charge_permission(string $uri): void
    {
        $result = $this->probe($uri, ['PROBE_PERMISSION' => 'browse-charger-reports']);

        $this->assertTrue($result['finished'], "{$uri}: the account holding browse-charger-reports was refused");
        $this->assertStringNotContainsString('Permission denied', $result['printed'], "{$uri}");
    }
}
