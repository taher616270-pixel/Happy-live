<?php

namespace Modules\AgencyApp\Actions;

use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class KickOfAgencyAction extends RowAction
{
    public $name;
    public function __construct($id = 0)
    {
        $this->name = __("agencyapp::dashboard.kickAgency");
        parent::__construct();
    }
    public function handle(Model $model, Request $request)
    {
        // the owner of the host agency he is in stays in it (owner 11-14, HostAgencyRules in the membership); a host who owns a charge
        // agency is a host like any other and may be taken out
        try {
            // a panel account takes a host out of an agency of its reach only (Mariam 11-16)
            \Modules\AgencyApp\Support\Agencies\PanelHostRemoval::assertInReach($model);
            app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($model);
        } catch (\Modules\AgencyApp\Support\Roles\AgencyMembershipRefused $refused) {
            throw ValidationException::withMessages(['error' => $refused->getMessage()]);
        }
//        $model->save ();
        return $this->response()->success (__('agencyapp::dashboard.successful'));
    }

    public function dialog()
    {
        $this->confirm(__("agencyapp::dashboard.chickKickAgency"),'',[]);
    }
}
