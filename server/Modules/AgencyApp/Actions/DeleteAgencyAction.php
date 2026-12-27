<?php

namespace Modules\AgencyApp\Actions;

use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Services\Agencies\AgencyDeletion;
use Modules\AgencyApp\Services\Agencies\AgencyDeletionRefused;

/**
 * The platform admin deletes a host agency (owner 11-13): the dialog takes the agency its members move to, picked from the list or written as
 * its ID (asked with none, an agency that has members is refused with their count); AgencyDeletion does the rest in one transaction, or refuses in the admin's words.
 * Only the platform panel deletes agencies: a region or a country reads them.
 */
class DeleteAgencyAction extends RowAction
{
    use \Modules\AgencyApp\Actions\Concerns\ScopesAgencyActions;

    public $name;

    public $id;

    public function __construct($id = 0)
    {
        $this->id = $id;
        $this->name = __('agencyapp::dashboard.delete_agency');
        parent::__construct();
    }

    public function authorize($user, $model): bool
    {
        return $user && $model instanceof Agency
            && \App\Http\Middleware\AuthenticateWeb::panelOwnsType('admin', $user->type)
            && ($this->actorIsUnrestricted($user) || $user->can('agencies.delete-agency'));
    }

    public function handle(Model $model, Request $request)
    {
        $picked = $request->input('target_agency_id');
        $written = trim((string) $request->input('target_agency_written'));
        $target = $written !== '' ? $written : $picked;
        $targetId = is_numeric($target) && (int) $target > 0 ? (int) $target : null;

        try {
            $done = app(AgencyDeletion::class)->delete((int) $model->getKey(), $targetId);
        } catch (AgencyDeletionRefused $refused) {
            return $this->response()->error($refused->getMessage());
        }

        return $this->response()->success(__('agencyapp::dashboard.delete_agency_done', ['moved' => $done['moved'], 'usd' => $done['forfeited_usd']]))->refresh();
    }

    /**
     * The agency to move the members to, picked or written. The member count is not read here (the form is drawn for every row of the grid):
     * a deletion asked with no target is refused with the count, in the admin's words.
     */
    public function form()
    {
        $this->select('target_agency_id', __('agencyapp::dashboard.delete_agency_target'))->options(function () {
            $options = \Illuminate\Support\Facades\Cache::remember('agencies_delete_target_options', 300, fn () => Agency::query()->orderByDesc('id')->get(['id', 'name'])
                ->mapWithKeys(fn (Agency $a) => [$a->id => $a->id . ' - ' . $a->name])->toArray());
            unset($options[(int) $this->id]);

            return $options;
        });
        $this->text('target_agency_written', __('agencyapp::dashboard.delete_agency_target_id'));
    }
}
