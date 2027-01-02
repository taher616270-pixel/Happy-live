<?php

namespace Modules\Family\Admin\Actions;

use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;

class KickOfFamilyAction extends RowAction
{
    public $name;
    public function __construct($id = 0)
    {
        $this->name = __("family::dashboard.kickFamily");
        parent::__construct();
    }
    /**
     * @throws ValidationException
     */
    public function handle(Model $model, Request $request)
    {
        if (Family::query()->where('user_id', $model->id)->exists()) {
            throw ValidationException::withMessages(['error' => __('This User is the host Of family can\'t delete it go to remove family first')]);
        }
        $model->family_id = null;
        FamilyUser::query ()->where ('user_id',$model->id)->delete ();
        $model->save ();
        return $this->response()->success (__('family::dashboard.successful'));
    }

    public function dialog()
    {
        $this->confirm(__('family::dashboard.chickKick'),'',[]);
    }
}
