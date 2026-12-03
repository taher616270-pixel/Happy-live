<?php

namespace Modules\VoiceRooms\Admin\Actions;

use App\Facades\CustomNotification;
use App\Models\Ban;
use Modules\VoiceRooms\Entities\BanRoom;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Encore\Admin\Actions\Action;
use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;


class DeleteBansRoom extends Action
{
    public $id;

    public function name()
    {
        return __('Lift ban');
    }

    protected $selector = '.delete-ban';

    public function __construct( $id = 0  )
    {
        $this->id = $id;


        parent::__construct();

    }

    public function handle( \Illuminate\Http\Request $request)
    {

        $ban = BanRoom::find($request->id);
        if (!$ban) {
            return $this->response()->error(__('No active ban to lift'))->refresh();
        }
        $room = Room::find($ban->room_id);
        if (!$room) {
            return $this->response()->error(__('room not found'))->refresh();
        }

        // Lifted, not deleted: the row keeps who lifted it and when. duration is
        // cut to the hours served so the readers that still ask
        // created_at + duration > now agree the ban is over.
        $now = now();
        $lifted = BanRoom::query()
            ->whereKey($ban->id)
            ->whereNull('lifted_at')
            ->whereRaw('created_at + INTERVAL duration HOUR > ?', [$now])
            ->update([
                'lifted_at' => $now,
                'lifted_by' => \Illuminate\Support\Facades\Auth::id(),
                'duration' => Ban::hoursServedExpression($now),
                'updated_at' => $now,
            ]);

        if ($lifted === 0) {
            return $this->response()->error(__('No active ban to lift'))->refresh();
        }

        $room->update(['room_status' => 1]);
        return $this->response()->success('success')->refresh();
    }


    public function form()
    {
        $this->hidden('id', __('id'))->default($this->id);
        // $this->hidden('ban_type_id', __('id'))->default($this->ban_type_id);

        $this->confirm(__('voicerooms::messages.confirm_delete'), __('voicerooms::messages.are_you_sure'), [
            'icon' => 'warning',
            'showCancelButton' => true,
            'confirmButtonText' => __('voicerooms::messages.yes_delete'),
            'cancelButtonText' => __('voicerooms::messages.cancel'),
        ]);    }


    public function html()
    {
        return '<a href="#" onclick="pu(\'' . $this->id .'\', \')" class="pnl-btn pnl-btn--primary pnl-btn--sm delete-ban">'.__('admin.delete').'</a>
        <script>
            function pu(val, type, ban_type_id) {
                console.log(val, type, ban_type_id)
                $("#uid").val(val);
                $("#type").val(type);
                $("#deleteModal").modal("hide");
                $("#ban_type_id").val(ban_type_id);

            }
        </script>';
    }

}
