<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Encore\Admin\Grid;
use Encore\Admin\Grid\Exporters\CsvExporter;

/**
 * Export is closed on every grid of the panel unless the page asks for it by name: `$grid->disableExport(false)`.
 *
 * Two things at once, at the one point every grid shares (Grid::init, inside the constructor):
 *  - the Export button is off by default, so a new screen never offers a download nobody decided on;
 *  - the request `?_export_=all` is refused (403) on a grid that did not ask. The vendor grid starts the download from the request alone -
 *    `disableExport()` only hides the button - so a closed grid used to stream every row its filters reach to anyone who typed the parameter.
 *
 * A page that sets its own exporter class (`$grid->exporter(...)`) replaces the gate and answers for itself.
 */
final class GridExport
{
    public static function register(): void
    {
        Grid::init(function (Grid $grid) {
            $grid->disableExport();
            $grid->exporter(new class () extends CsvExporter {
                public function export()
                {
                    abort_unless($this->grid->showExportBtn(), 403);

                    return parent::export();
                }
            });
        });
    }
}
