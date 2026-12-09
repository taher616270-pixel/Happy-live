<?php

namespace Modules\AgencyApp\Exports;

use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

use Maatwebsite\Excel\Concerns\WithHeadings;

use Maatwebsite\Excel\Concerns\FromCollection;

class ChargeAgencyExporter implements FromCollection, WithHeadings
{
    public $id;

    public $uiid;

    public function __construct($id = null,  $uid = null)
    {
        $this->id = $id;

        $this->uid = $uid;
    }

    public function collection()
    {
       
                $agencies = ShippingAgency::with(['owner.profile'])
            ->when($this->id, function ($query) {
                $query->where('id', $this->id);
            })
            ->when($this->uid, function ($query) {
                $search = $this->uid;
                $query->whereHas('owner', function ($q) use ($search) {
                    $q->Where('uid', 'like', "%$search%");
                });
            })
            ->get();

        $arr = [];

        foreach ($agencies as $agency) {
            $arr[] = [
                'id' => $agency->id,
                'name' => $agency->name,
                'owner_name' => optional($agency->owner)->name ?? '-',
                'owner_uid' => optional($agency->owner)->uid ?? '-',
                'owner_phone' => '"' . optional($agency->owner)->phone . '"',
                'charge_agency' => app(\Modules\PaymentGateways\Contracts\ChargeAgencyGrants::class)->isGranted((int) $agency->id) ? 'Yes' : 'No',
                'appear_charger_agency' => optional($agency->owner)->appear_charger_agency ? 'Yes' : 'No',
                'is_frozen' => $agency->is_frozen ? 'Yes' : 'No',
            ];
        }

        return collect($arr);
    }

    public function headings(): array
    {
        return [
            __('ID'),
            __('Agency Name'),
            __('Owner Name'),
            __('Owner UID'),
            __('Owner Phone'),
            __('Charge Agency_'),
            __('Appear Charger Agency'),
            __('Is Frozen'),
        ];
    }
}
