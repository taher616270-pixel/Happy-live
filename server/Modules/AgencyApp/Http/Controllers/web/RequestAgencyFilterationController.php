<?php

namespace Modules\AgencyApp\Http\Controllers\web;

use Modules\AgencyApp\Entities\Agency;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use App\Services\AppFeatureService;
use App\Admin\Controllers\MainController;

class RequestAgencyFilterationController extends MainController
{
    use \Modules\AgencyApp\Http\Controllers\web\Concerns\AgencyRequestScreen;


    public function __construct()
    {
        (new AppFeatureService)->validateStatusEnable("agencies");
    }
    public $permission_name = 'request-agency-history';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Agency'))
            ->body($this->grid()));
    }
    protected $title = 'Agency';

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new Agency());
        $grid->model()->where('status', '!=', 0)->with([
            'owner',
            'additionalInfo',
            'additionalInfo.country',

        ])
            ->orderByDesc("id")->whereHas('additionalInfo', function ($query) {
                $query->where('status', '!=', 0);
            });
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('owner.uid', __('uid'));
            });
            $filter->equal('status', __('Status'))->radio([
                ''   => 'All',
                1    => __("accept"),
                2    => __("denied"),
            ]);
        });
        $grid->column('id', __('Id'));
        $grid->column('owner.name', trans('name'));
        $grid->column('ownerUid', trans('uid'))->display(function ($q) {
            return @$this->owner->uid ?? '';
        });
        $grid->column('status', __('status'))->display(function ($q) {
            return $this->status == 1 ? __("accept") : __("denied");
        });
        $grid->column('name', __('Name'));
        $grid->column('phone', __('whats app'));
        $grid->column('additionalInfo.country', __('country'));
        $grid->column('img', __('Img'))->image('', 30);
        $grid->column('additionalInfo.gmail', __('Email'));
        $grid->column('additionalInfo.video', __('video'))->display(function () {
            // Assuming you have a 'video_path' field in your model
            $videoPath = e(\App\Helpers\StorageHelper::url($this->additionalInfo?->video));

            // You can customize the HTML to embed the video
            return "<video width='150' height='100' controls><source src='$videoPath' type='video/mp4'>Your browser does not support the video tag.</video>";
        });

        $grid->column('additionalInfo.face_image_nationalId', __('face nationalId'))->display(function () {
            $img = $this->additionalInfo?->face_image_nationalId;
            if ($img == null || $img == '') {
                return 'No image founded';
            }

            $imageUrl = \App\Helpers\StorageHelper::url($img);
            $imageUrl = e($imageUrl);
            return "<a href='{$imageUrl}' target='_blank' rel='noopener noreferrer'><img src='{$imageUrl}' style='height: 50px;'></a>";
        });
        $grid->column('additionalInfo.back_image_nationalId', __('back nationalId'))->display(function () {
            $img = $this->additionalInfo?->back_image_nationalId;
            if ($img == null || $img == '') {
                return 'No image founded';
            }

            $imageUrl = \App\Helpers\StorageHelper::url($img);
            $imageUrl = e($imageUrl);
            return "<a href='{$imageUrl}' target='_blank' rel='noopener noreferrer'><img src='{$imageUrl}' style='height: 50px;'></a>";
        });

        $grid->column('additionalInfo.salary', __('earnings'));
        $grid->column('additionalInfo.host', 'host');
        $grid->column('additionalInfo.user_id', __('ID of the user who referred you to us'));
        $grid->column('additionalInfo.history_app_info', __('The platform you worked on'));
        $grid->actions(function ($actions) {
            $model = $actions->row;
            $actions->disableEdit();
            $actions->disableView();
            $actions->disableDelete();
        });
        $grid->disableCreateButton();

        return $grid;
    }

}
