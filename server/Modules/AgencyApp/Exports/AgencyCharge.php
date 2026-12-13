<?php

namespace Modules\AgencyApp\Exports;


use Modules\AgencyApp\Entities\Agency;
use Modules\Wallet\Entities\Charge;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;

class AgencyCharge implements FromView
{
    protected $agency_id;

    public function __construct($agency_id)
    {
        $this->agency_id = $agency_id;
    }

    public function view(): View
    {
        $agencyId = $this->agency_id;
        $agency = Agency::find($agencyId);
        $charges = Charge::query()
            ->when(request('receiver_type'), function ($q) {
                $q->where('user_type', request('receiver_type'));
            })
            ->when(request('receiver_id'), function ($q) {
                $q->where('user_id', request('receiver_id'));
            })
            ->when(request('sender_type'), function ($q) {
                $q->where('charger_type', request('sender_type'));
            })
            ->when(request('sender_id'), function ($q) {
                $q->where('charger_id', request('sender_id'));
            })
            // the agency's two sides in ONE group: a bare orWhere here would make the SQL `(filters AND received) OR sent`, and the
            // filters above would not apply to what the agency sent
            ->where(function ($query) use ($agencyId) {
                $query->where(function ($received) use ($agencyId) {
                    $received->where('user_id', $agencyId)->where('user_type', 'agency');
                })->orWhere(function ($sent) use ($agencyId) {
                    $sent->where('charger_id', $agencyId)->where('charger_type', 'agency');
                });
            })
            ->orderByDesc('id')
            ->get();

        return view('agencyapp::excel.chargeAgency', compact('charges', 'agency'));
   
   
      
    }
}
