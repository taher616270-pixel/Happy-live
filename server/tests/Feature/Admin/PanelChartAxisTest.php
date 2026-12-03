<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * The line chart (the dashboard's registrations) keeps the first and the last date of its time axis inside the canvas: centred on the edge tick, the first
 * date of a right-to-left axis was cut in half by the canvas edge, so the Arabic dashboard read half a month name at its right corner.
 */
class PanelChartAxisTest extends TestCase
{
    public function test_the_line_chart_aligns_the_first_and_the_last_date_of_its_axis_inward(): void
    {
        $source = (string) file_get_contents(resource_path('views/admin/partials/chartjs.blade.php'));
        $start = strpos($source, 'function line()');
        $end = strpos($source, 'function donut()');

        $this->assertNotFalse($start, 'the partial has line()');
        $this->assertNotFalse($end, 'the partial has donut() after it');
        $line = substr($source, (int) $start, (int) $end - (int) $start);
        $this->assertStringContainsString("align: 'inner'", $line);
        // pushed inward the two end dates need room: on a phone the first two overlapped until a date is dropped when it comes within 24px of the next
        $this->assertMatchesRegularExpression('/autoSkipPadding:\s*(?:2[4-9]|[3-9]\d)\b/', $line);
    }
}
