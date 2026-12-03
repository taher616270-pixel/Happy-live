<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * meow-live-backend#464. The charge reports hide their export button (disableExport()), and the
 * grid exported on `?_export_=all` anyway. Every one of them - the user, country and region reports, the
 * country aggregate and the region aggregate - refuses it with a 403 from the server. (The user charge report is not in the list: the wallet
 * feature offers its export on purpose (allowExport in ChargeReportTrait, commit 4df8afa683) and the permission gate of that page is judged by
 * ChargeReportsPermissionDeniedTest.)
 *
 * Deliberately NOT a DatabaseTransactions test: the probe is another PHP process that writes its own rows,
 * and would wait on this test's open transaction.
 */
class ChargeReportExportRefusedTest extends TestCase
{
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;

    // the probe is another PHP process: it commits its admin account and the operation_log / ips rows of its request
    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    /**
     * One page asked for in its own PHP process (the probe ChargeReportsPermissionDeniedTest uses). An export
     * that is not refused ends in exit() with a CSV on stdout, which would end phpunit itself - so the answer is
     * read from what the process printed: it must have RETURNED a 403, and no row may have come out.
     */
    private function probe(string $uri): array
    {
        $process = proc_open(
            [PHP_BINARY, base_path('Modules/PaymentGateways/Tests/Support/Scripts/charge_report_denied_probe.php'), $uri],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            base_path(),
            array_merge(getenv(), ['PROBE_AS_ADMINISTRATOR' => '1'])
        );
        $this->assertIsResource($process, 'could not start the probe process');

        $stdout = stream_get_contents($pipes[1]);
        $stderr = substr((string) stream_get_contents($pipes[2]), 0, 400);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $start = strrpos($stdout, '{"uri"');
        $this->assertNotFalse($start, "the probe printed no result for {$uri}: " . substr($stdout, 0, 300) . " ERR " . $stderr);

        $result = json_decode(substr($stdout, $start), true);

        // the region and country charge reports are routed by the positions feature: on a server without it they are an ordinary 404, and what is
        // being judged here (the refusal of an export, the permission gate) does not exist there
        if (($result['status'] ?? null) === 404 && ! \Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id')) {
            $this->markTestSkipped("{$uri} is routed by the admin_positions feature, which is not installed here: feature:install admin_positions");
        }

        return $result;
    }

    /** @return array<string, array{0: string}> */
    public static function exportPages(): array
    {
        $pages = [
            'country report' => '/admin/country-charges-report/{country}',
            'region report' => '/admin/region-charges-report/{region}',
            'country aggregate' => '/admin/country-charges-reports',
            'region aggregate' => '/admin/region-charges-reports',
        ];
        $rows = [];

        foreach ($pages as $name => $uri) {
            foreach (['all' => '_export_=all', 'this page' => '_export_=page:1', 'selected' => '_export_=selected:1,2'] as $mode => $query) {
                $rows["{$name}, {$mode}"] = ["{$uri}?{$query}"];
            }
        }

        return $rows;
    }

    #[DataProvider('exportPages')]
    public function test_the_export_is_refused_by_the_server_not_just_hidden(string $uri): void
    {
        $result = $this->probe($uri);

        $this->assertTrue($result['finished'], "{$uri}: the request did not return - the grid exported (exit() with the rows): " . substr((string) $result['printed'], 0, 120));
        $this->assertSame(403, $result['status'], $uri);
        $this->assertStringNotContainsString('transaction id', (string) $result['printed'], 'a CSV header came out');
    }

    public function test_the_same_probe_serves_the_page_without_an_export_request(): void
    {
        $result = $this->probe('/admin/region-charges-reports');

        $this->assertTrue($result['finished']);
        $this->assertSame(200, $result['status'], 'control: without _export_ the aggregate page is served');
    }

    /** the user charge report is the one that offers its export on purpose: it is served, not refused (it exits with the CSV, as the grid does) */
    public function test_the_user_report_serves_its_export_and_does_not_refuse_it(): void
    {
        foreach (['all' => '_export_=all', 'this page' => '_export_=page:1'] as $mode => $query) {
            $result = $this->probe("/admin/user-charges-report/{user}?{$query}");

            $this->assertNotSame(403, $result['status'], "the user report refused its export ({$mode})");
            $this->assertFalse($result['finished'], "the user report did not export ({$mode}): it answered a page");
            $this->assertNull($result['status'], "the user report answered a page instead of its export ({$mode})");
        }
    }
}
