<?php

namespace Modules\Events\Http\Actions;

use Encore\Admin\Actions\Action;
use Illuminate\Http\Request;
use Modules\Events\Services\EventRewardReportsService;

class EventReportAction extends Action
{
    public $name;
    public $options = [];
    public $id ;
    public $type;

    public function __construct ($id=0,$type=null)
    {
        $this->id = $id;
        $this->type=$type;
        parent::__construct ();
    }

    /**
     * The take-back itself (the row lock that makes a double click a no-op, the coins / vip / ware / medal reversal) lives in
     * EventRewardReportsService::reclaimOrReason(), the one copy the API also uses.
     */
    public function handle(Request $request)
    {
        $reason = app(EventRewardReportsService::class)->reclaimOrReason((string) $request->input('type'), (int) \request('id'));

        if ($reason !== null) {
            return $this->response()->error(__($reason))->refresh();
        }

        return $this->response()->success('success')->refresh();
    }


    /** the confirm step before a prize is taken back (the click sends the button's data-id and data-type, no script of ours) */
    public function dialog()
    {
        $this->confirm(__('event_report_return_confirm'), '', []);
    }

    public function html()
    {
        return \Illuminate\Support\Facades\Blade::render(
            '<x-panel.button variant="danger" size="sm" :class="$class" :data-id="$id" :data-type="$type">{{ __(\'return\') }}</x-panel.button>',
            ['class' => $this->getElementClass(), 'id' => (int) $this->id, 'type' => (string) $this->type]
        );
    }
}
