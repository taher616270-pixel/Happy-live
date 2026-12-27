<?php

namespace Modules\AgencyApp\Exports;

use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Illuminate\Support\Facades\DB;

use Maatwebsite\Excel\Facades\Excel;

use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\FromCollection;


class WalletExportUser  implements FromCollection, WithHeadings
{




    protected $fileName = 'users_list.csv';
    protected $headings = [
        "id",
        "name",
        'balance',
        'expenses',
        'salary',

    ];

    public $uid;
    protected $month;
    protected $year;


    public function __construct($uid = null, $month = null, $year = null)
    {
        $this->uid = $uid;
        $this->month = $month;
        $this->year = $year;
    }

    /**
     * @inheritDoc
     */
    public function collection()
    {
        $uid = $this->uid;
        $month = $this->month;
        $year = $this->year;
        $query = User::query();

        if ($this->uid) {
            $query->where('uid',  $uid);
        }

        $users = $query->get();
      

        $arr = [];

        foreach ($users as $user) {

            $arr[] = [
                'id' => $user->id,
                'name' => $user->name,
                'balance' => round($user->sumNetSalary($month, $year) ?? 0, 2) . '💲',
                'withdrawal' => round($user->sumCutAmount($month, $year)?? 0, 2) . '💲',
                'salary' => round($user->sumSalary($month, $year) ?? 0, 2) . '💲',

            ];
        }

        return collect($arr);
    }


    public function headings(): array
    {
        return [
            __("id", [], 'ar'),
            __('name', [], 'ar'),
            __('net earnings', [], 'ar'),
            __('withdrawal', [], 'ar'),
            __('earnings', [], 'ar'),

        ];
    }
}
