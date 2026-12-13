<?php

namespace Modules\AgencyApp\Exports;

use App\Support\Boundaries;
use Carbon\Carbon;

use Modules\AgencyApp\Entities\ExchangeLog;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\FromCollection;


class ExchangeDiamondExporter  implements FromCollection, WithHeadings
{

    protected $fileName = 'exchange_diamonds.csv';
    protected $headings = [
        "id",
        "charger",
        'uid',
        'diamonds',
        'amount',
        'status',
        'date',
    ];
    public $from_date;
    public $to_date;
    public $uid;

    public function __construct($uid = null, $from_date = null, $to_date = null)
    {
        $this->uid = $uid;
        $this->from_date = $from_date;
        $this->to_date = $to_date;
    }

    /**
     * @inheritDoc
     */
    public function collection()
    {
        $query = ExchangeLog::with('user');
        $uid  = $this->uid;
        $start = $this->from_date;
        $end =  $this->to_date;

        if ($this->uid) {

            $query->whereHas('user', function ($q) use ($uid) {
                $q->where('uid',  $uid);
            });
        }
        if ($start && $end) {
            $query->whereBetween('created_at', [Boundaries::startOfDate($start), Boundaries::window(Boundaries::DAY, Boundaries::startOfDate($end))[1]]);
        }

        $exchanges = $query->get();

        $arr = [];

        foreach ($exchanges as $exchange) {


            $arr[] = [
                'id' => $exchange->id,
                'charger' => (@$exchange->user->name ?? ''),
                'uid' => (@$exchange->user->uid ?? ''),
                'diamonds' => $exchange->diamonds . ' 💎',
                'amount' => $exchange->value,
                'status' => $exchange->status == 1 ? __('Success') : __('Failed'),
                'date' => $exchange->created_at,

            ];
        }

        return collect($arr);
    }


    public function headings(): array
    {
        return [
            __("id", [], 'ar'),
            __('charger', [], 'ar'),
            __('charger uid', [], 'ar'),
            __('diamonds', [], 'ar'),
            __('amount', [], 'ar'),
            __('status', [], 'ar'),
            __('date', [], 'ar'),

        ];
    }
}
