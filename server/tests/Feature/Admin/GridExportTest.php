<?php

namespace Tests\Feature\Admin;

use App\Admin\Controllers\OperationLogController;
use Encore\Admin\Auth\Database\OperationLog;
use Encore\Admin\Grid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Export is closed on every grid unless the page asks for it by name (`disableExport(false)`): no button, and no download from the request alone.
 * The base asks for it on one grid, the operation log.
 */
class GridExportTest extends TestCase
{
    public function test_a_grid_that_did_not_ask_has_no_export_button(): void
    {
        $grid = new Grid(new OperationLog());

        $this->assertFalse($grid->showExportBtn());
    }

    public function test_a_closed_grid_refuses_the_export_request_instead_of_streaming_its_rows(): void
    {
        request()->query->set('_export_', 'all');
        $grid = new Grid(new OperationLog());

        try {
            $grid->render();
            $this->fail('the export of a closed grid must be refused');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_a_page_that_asks_gets_the_button_and_the_base_asks_on_the_operation_log_only(): void
    {
        $grid = new Grid(new OperationLog());
        $grid->disableExport(false);
        $this->assertTrue($grid->showExportBtn());

        $log = (new \ReflectionMethod(OperationLogController::class, 'grid'))->invoke(new OperationLogController());
        $this->assertTrue($log->showExportBtn(), 'the operation log offers its download');

        $others = [];
        foreach (glob(app_path('Admin/Controllers/*.php')) ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), 'disableExport(false)') && basename($file) !== 'OperationLogController.php') {
                $others[] = basename($file);
            }
        }
        $this->assertSame([], $others, 'only the operation log asks for an export in the base');
    }
}
