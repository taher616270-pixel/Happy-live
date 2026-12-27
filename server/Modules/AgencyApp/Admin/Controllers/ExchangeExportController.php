<?php

namespace Modules\AgencyApp\Admin\Controllers;

use App\Http\Controllers\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\AgencyApp\Exports\ExchangeChargeExport;
use Modules\AgencyApp\Exports\ExchangeCoinExporter;
use Modules\AgencyApp\Exports\ExchangeDiamondExporter;

/**
 * The exchange histories as CSV (diamonds, coins, charges). They were the base's ExportController; the rows are the wallet's.
 */
class ExchangeExportController extends Controller
{
    public function exchangeDiamondExcel()
    {
        $from_date = request('from_date');
        $to_date = request('to_date');
        $uid = request('uid');

        return Excel::download(
            new ExchangeDiamondExporter($uid, $from_date, $to_date),
            'exchange_diamonds.csv'
        );
    }

    public function exchangeCoinExcel()
    {
        $from_date = request('from_date');
        $to_date = request('to_date');
        $uid = request('uid');
        $trx = request('trx');
        $status = request('status');
        $method = request('method');

        return Excel::download(
            new ExchangeCoinExporter($uid, $from_date, $to_date, $trx, $status, $method),
            'exchange_coins.csv'
        );
    }

    public function exchangeChargeExcel()
    {
        $from_date = request('from_date');
        $to_date = request('to_date');
        $filtering = request('filtering');
        $name = request('name');
        $type = request('filter_type');

        return Excel::download(
            new ExchangeChargeExport($name, $from_date, $to_date, $filtering, $type),
            'exchange_charges.csv'
        );
    }
}
