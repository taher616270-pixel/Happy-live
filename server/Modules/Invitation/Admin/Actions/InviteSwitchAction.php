<?php

namespace Modules\Invitation\Admin\Actions;

use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;


class InviteSwitchAction extends RowAction
{

    public function name()
    {
        return @$this->row->userSetting->show_invite_code
            ? __('Disable Show Invite Code')
            : __('Enable Show Invite Code');
    }

    public function handle(Model $model)
    {
        $userSetting = $model->userSetting;

        // a user without a settings row (created outside the observer, or half-made): nothing to toggle, say so
        if (! $userSetting) {
            return $this->response()->error(__('User settings not found'))->refresh();
        }

        $userSetting->show_invite_code = !$userSetting->show_invite_code;
        $userSetting->save();

        $statusMsg = $userSetting->show_invite_code
            ? __('Show invite code has been enabled!')
            : __('Show invite code has been disabled!');

        $response = $userSetting->show_invite_code ? 'success' : 'error';

        return $this->response()->$response($statusMsg)->refresh();
    }

    public function icon()
    {
        $userSetting = @$this->row->userSetting;
        return ($userSetting && $userSetting->show_invite_code) ? 'fa-toggle-on' : 'fa-toggle-off';
    }

    public function dialog()
    {
        $msg = @$this->row->userSetting->show_invite_code
            ? __('invitation::dashboard.confirm_disable_invite_code')
            : __('invitation::dashboard.confirm_enable_invite_code');

        $this->confirm($msg, '', []);
    }
}
