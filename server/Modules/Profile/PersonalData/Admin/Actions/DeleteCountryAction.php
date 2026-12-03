<?php

namespace Modules\Profile\PersonalData\Admin\Actions;

use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\Profile\PersonalData\Entities\Country;
use Modules\Profile\PersonalData\Services\CountryRemoval;

/**
 * Delete a country from the Countries page, after the admin confirms. The people who live in it are left with no country; a country anything
 * else still uses is refused and the answer says what uses it (CountryRemoval). The button reaches here through the handle-action route, never
 * through the grid that drew it, so the permission is checked here.
 */
class DeleteCountryAction extends RowAction
{
    public $name;

    public function __construct()
    {
        parent::__construct();
        $this->name = __('country_admin.delete');
    }

    public function authorize($user, $model = null): bool
    {
        return $user && $model instanceof Country && ($user->can('*') || $user->can('delete-country'));
    }

    /** one text for every row: the script of a row action is drawn once for the whole grid, so it cannot carry one country's numbers (the Users column has them) */
    public function dialog()
    {
        $this->confirm(__('country_admin.delete_title'), __('country_admin.delete_text'));
    }

    public function handle(Model $model, Request $request)
    {
        $blockers = CountryRemoval::blockers((int) $model->id);
        if ($blockers !== []) {
            $links = collect($blockers)->map(fn ($n, $k) => $k . ': ' . $n)->implode(', ');

            return $this->response()->error(__('country_admin.in_use', ['country' => $model->transName(), 'links' => $links]));
        }
        CountryRemoval::remove($model);

        return $this->response()->success(__('country_admin.deleted'))->refresh();
    }
}
