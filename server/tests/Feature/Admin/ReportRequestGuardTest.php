<?php

namespace Tests\Feature\Admin;

use App\Admin\Support\ReportRequestGuard;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ReportRequestGuardTest extends TestCase
{
    private function answer(array $query, bool $allowExport): ?int
    {
        $this->app->instance('request', Request::create('/admin/report', 'GET', $query));
        try {
            ReportRequestGuard::refuse(['page'], $allowExport);
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }

        return null;
    }

    public function test_export_is_refused_by_default(): void
    {
        $this->assertSame(403, $this->answer(['_export_' => 'all'], false));
        $this->assertSame(403, $this->answer(['_export_' => ['all']], false));
    }

    public function test_a_report_that_allows_export_lets_one_value_through_and_still_refuses_an_array(): void
    {
        $this->assertNull($this->answer(['_export_' => 'all'], true));
        $this->assertSame(422, $this->answer(['_export_' => ['all']], true));
    }

    public function test_the_other_refusals_stay_with_export_allowed(): void
    {
        $this->assertSame(422, $this->answer(['_columns_' => ['a']], true));
        $this->assertSame(422, $this->answer(['page' => ['1']], true));
        $this->assertNull($this->answer(['_sort' => ['column' => 'id']], true));
    }
}
