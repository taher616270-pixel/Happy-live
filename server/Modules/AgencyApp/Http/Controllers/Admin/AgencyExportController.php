<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\AgencyApp\Exports\AgencyExporter;
use Modules\AgencyApp\Exports\ChargeAgencyExporter;
use Modules\AgencyApp\Exports\UserExporter;
use Modules\AgencyApp\Exports\WalletExportAgency;
use Modules\AgencyApp\Exports\WalletExportUser;

/**
 * The agencies' CSV exports (hosts' targets and earnings, an agency's report, the charging agencies, the hosts' and agencies' wallets
 * by month). They were the base's ExportController; the rows they read are this feature's.
 */
class AgencyExportController extends Controller
{
    public function usersSalaryTargets()
    {
        if (! \Modules\AgencyApp\Support\TargetMonth::panelFilter(request())) {
            return back();
        }
        $export = new UserExporter();
        $fileName = 'users_target_salary.csv';

        return Excel::download($export, $fileName);
    }

    public function usersAgencyTargets()
    {
        if (! \Modules\AgencyApp\Support\TargetMonth::panelFilter(request())) {
            return back();
        }
        $month = request('month');
        $year = request('year');
        $id = request('id');

        return Excel::download(
            new AgencyExporter($id, $month, $year),
            'agency_report.csv'
        );
    }

    public function chargeAgencies()
    {
        $uid = request('owner')['uid'] ?? null;
        $id = request('id') ?? null;

        $export = new ChargeAgencyExporter($id, $uid);
        $fileName = 'charge_agencies_' . now()->format('Y_m_d_His') . '.csv';

        return Excel::download($export, $fileName);
    }

    public function walletExportUser()
    {
        if (! \Modules\AgencyApp\Support\TargetMonth::panelFilter(request())) {
            return back();
        }
        $id = request('uid');
        $month = request('month');
        $year = request('year');
        $export = new WalletExportUser($id, $month, $year);
        $fileName = 'wallet_users.csv';

        return Excel::download($export, $fileName);
    }

    public function walletExportAgency()
    {
        if (! \Modules\AgencyApp\Support\TargetMonth::panelFilter(request())) {
            return back();
        }
        $id = request('id');
        $month = request('month');
        $year = request('year');

        $export = new WalletExportAgency($id, $month, $year);
        $fileName = 'wallet_agencies.csv';

        return Excel::download($export, $fileName);
    }
}
