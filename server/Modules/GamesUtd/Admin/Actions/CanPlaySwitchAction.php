<?php

namespace Modules\GamesUtd\Admin\Actions;

use App\Events\UserStatus;
use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Encore\Admin\Facades\Admin;


/**
 * Whether a user may play the games (users.can_play: 2 on, 3 off), a row action of the users and hosts lists. The old
 * class name stays an alias, so open pages and queued actions keep working.
 */
class CanPlaySwitchAction extends RowAction
{
    public function name()
    {
        return $this->row->can_play == 2
            ? __('Disable Can Play')
            : __('Enable Can Play');
    }

    public function handle(Model $model)
    {
        $model->can_play = $model->can_play == 2 ? 3 : 2;
        $model->save();

        $msg = $model->can_play == 2
            ? __('Can play has been enabled!')
            : __('Can play has been disabled!');

        $response = $model->can_play == 2 ? 'success' : 'error';

        if($model->online){
            $can_play = $model->can_play ?? 0;
            $show_invite_code = $model->show_invite_code ?? 0;
            broadcast(new UserStatus(['show_invite_code' => $show_invite_code == 1 ? true : false, 'game_available' => $can_play == 2 ? true : false], $model->id));
        }
        
        return $this->response()->$response($msg)->refresh();
    }

    public function icon()
    {
        return $this->row->can_play == 2 ? 'fa-toggle-on' : 'fa-toggle-off';
    }

    public function dialog()
    {
        $msg = $this->row->can_play == 2
            ? __('games::dashboard.confirm_disable_can_play')
            : __('games::dashboard.confirm_enable_can_play');

        $this->confirm($msg, '', []);
    }
}
