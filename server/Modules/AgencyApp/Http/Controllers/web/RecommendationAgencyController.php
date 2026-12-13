<?php

namespace Modules\AgencyApp\Http\Controllers\web;

use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Encore\Admin\Widgets\Table;
use App\Services\AppFeatureService;

use Encore\Admin\Controllers\AdminController;
use Modules\AgencyApp\Entities\AdditionalInfo;


class RecommendationAgencyController extends AdminController
{
    /** the list of this page; its other actions are the `<action>-recommendation-agencies` of the identity pages (see the middleware) */
    public const BROWSE = 'agencies.browse-recommendation-agencies';

    public function __construct()
    {
        (new AppFeatureService)->validateStatusEnable("agencies");

        // every action of the resource is gated by its permission: see the middleware
        $this->middleware(\Modules\AgencyApp\Http\Middleware\EnforceRecommendationAgenciesSlug::class);
    }
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'RecommendationAgencies';

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new User());
        $grid->model()->whereHas('additionalInfo',function($q) 
        {
            $q->where('status', 1);

        });
        
        $grid->quickSearch();
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('uid', __('uid'));
            });
        });
        $grid->column('uid', __('uid'));
        $grid->column('name', __('name'));
        // the infos and the agencies of the whole page, read once (the two columns below ask for them for every row)
        $infosOf = [];
        $agencies = [];
        $grid->model()->collection(function ($users) use (&$infosOf, &$agencies) {
            $infosOf = AdditionalInfo::whereIn('user_id', $users->pluck('id'))->get(['user_id', 'agency_id'])->groupBy('user_id')->all();
            // one list of agencies in agency order, as the per-row `whereIn('id', ...)->get()` answered: an agency once however many infos
            // name it, in the agencies' own order and not in the order of the infos
            $agencies = Agency::whereIn('id', collect($infosOf)->flatten(1)->pluck('agency_id')->unique())->select('name', 'id')->orderBy('id')->get();

            return $users;
        });
        $grid->column('additional', __('agencies'))->modal(__('agencies'), function ($model) use (&$infosOf, &$agencies) {
            $ids = collect($infosOf[$this->id] ?? [])->pluck('agency_id')->all();
            $mine = collect($agencies)->filter(fn ($agency) => in_array($agency->id, $ids))->values();
            $filteredAgencies = $mine->map(function ($agency) {
                return array_map('e', $agency->only(["id", "name", ]));
            });
            return new Table([ __('ID'),__('Name')], $filteredAgencies->toArray());
        });
        $grid->column('count', __('count'))->display(function () use (&$infosOf) {
            return count($infosOf[$this->id] ?? []);
        });
        $grid->actions(function (Grid\Displayers\Actions $actions) {
            $actions->disableEdit();
            $actions->disableView();
        });
       
        $grid->disableCreateButton();

        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(AdditionalInfo::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('agency_id', __('Agency id'));
        $show->field('gmail', __('Gmail'));
        $show->field('face_image_nationalId', __('Face image nationalId'));
        $show->field('back_image_nationalId', __('Back image nationalId'));
        $show->field('country', __('Country'));
        $show->field('history_app_info', __('History app info'));
        $show->field('salary', __('Earnings'));
        $show->field('host', __('Host'));
        $show->field('created_at', __('Created at'));
        $show->field('updated_at', __('Updated at'));
        $show->field('status', __('Status'));
        $show->field('user_id', __('User id'));
        $show->field('video', __('Video'));

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new AdditionalInfo());

        $form->number('agency_id', __('Agency id'));
        $form->text('gmail', __('Gmail'));
        $form->text('face_image_nationalId', __('Face image nationalId'));
        $form->text('back_image_nationalId', __('Back image nationalId'));
        $form->text('country', __('Country'));
        $form->textarea('history_app_info', __('History app info'));
        $form->number('salary', __('Earnings'));
        $form->number('host', __('Host'));
        $form->switch('status', __('Status'));
        $form->number('user_id', __('User id'));
        $form->text('video', __('Video'));

        return $form;
    }
}
