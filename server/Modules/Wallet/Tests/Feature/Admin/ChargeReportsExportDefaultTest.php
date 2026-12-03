<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use Modules\Wallet\Admin\Concerns\ChargeReportTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 4df8afa683 opened the export of the charge reports for ALL three that use ChargeReportTrait (the country, region and country-aggregate
 * reports with the user one) when only the user charge report offers it. A report refuses the export unless it says so itself.
 */
final class ChargeReportsExportDefaultTest extends TestCase
{
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    public function test_a_report_that_says_nothing_about_the_export_refuses_it(): void
    {
        $report = new class {
            use ChargeReportTrait;

            protected function chargeReportScope($model): void
            {
            }

            protected function chargeReportHeader(): string
            {
                return '';
            }

            public function allows(): bool
            {
                return $this->chargeReportAllowsExport();
            }
        };

        $this->assertFalse($report->allows());
    }

    public function test_a_report_that_offers_the_export_on_purpose_says_true(): void
    {
        $report = new class {
            use ChargeReportTrait;

            protected function chargeReportScope($model): void
            {
            }

            protected function chargeReportHeader(): string
            {
                return '';
            }

            protected function chargeReportAllowsExport(): bool
            {
                return true;
            }

            public function allows(): bool
            {
                return $this->chargeReportAllowsExport();
            }
        };

        $this->assertTrue($report->allows());
    }

    /** @return array<string, array{0: string}> */
    public static function pages(): array
    {
        $rows = [];
        foreach (['country report' => '/admin/country-charges-report/{country}', 'region report' => '/admin/region-charges-report/{region}', 'country aggregate' => '/admin/country-charges-reports'] as $name => $uri) {
            foreach (['all' => '_export_=all', 'this page' => '_export_=page:1'] as $mode => $query) {
                $rows["{$name}, {$mode}"] = ["{$uri}?{$query}"];
            }
        }

        return $rows;
    }

    /** the page asked for in its own PHP process: an export that is not refused ends in exit() with a CSV, which would end phpunit itself */
    #[DataProvider('pages')]
    public function test_the_three_reports_answer_403_to_an_export_request(string $uri): void
    {
        $script = base_path('Modules/PaymentGateways/Tests/Support/Scripts/charge_report_denied_probe.php');
        if (! is_file($script)) {
            $this->markTestSkipped('the probe of the payment gateways tests is not in this checkout');
        }
        $process = proc_open([PHP_BINARY, $script, $uri], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), array_merge(getenv(), ['PROBE_AS_ADMINISTRATOR' => '1']));
        $this->assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $start = strrpos($stdout, '{"uri"');
        $this->assertNotFalse($start, "the probe printed no result for {$uri}: " . substr($stdout, 0, 300));
        $result = json_decode(substr($stdout, $start), true);

        if (($result['status'] ?? null) === 404) {
            $this->markTestSkipped("{$uri} is routed by a feature that is not installed here");
        }
        $this->assertTrue($result['finished'], "{$uri}: the grid exported (exit() with the rows): " . substr((string) $result['printed'], 0, 120));
        $this->assertSame(403, $result['status'], $uri);
    }
}
