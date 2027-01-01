<?php

namespace Modules\Vip\Admin\Actions;

use App\Models\User;
use Modules\Vip\Entities\UserVip;
use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeleteUserVipAction extends RowAction
{
    public $name;
    public function __construct($id = 0)
    {
        $this->name = __("vip::dashboard.delete");
        parent::__construct();
    }
    public function handle(Model $model, Request $request)
    {
        try {
            DB::beginTransaction();
            // the items the VIP gave to this exact subscription go with it (the bag decides which rows those are), and what the user wears of it comes off
            \Modules\Vip\Helpers\VipCommon::removeUserVip($model, true);
            DB::commit();
            return $this->response()->success(__('vip::dashboard.successful'))->refresh();
        } catch (\Exception $exception) {
            DB::rollBack();
            // #380: this transaction throws nothing of its own - every
            // exception reaching here is internal - and must not reach the
            // admin raw.
            \Log::error('DeleteUserVipAction: delete failed', [
                'vip_id' => $model->getKey(),
                'error' => $exception->getMessage(),
            ]);
            return $this->response()->error(__('api_responses.something_went_wrong'))->refresh();
        }
    }

    public function dialog()
    {
        $this->confirm(__('dashboard.chickDelete'), '', []);
    }
}
