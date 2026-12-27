<?php

namespace Modules\AgencyApp\Http\Controllers\web;

use Modules\AgencyApp\Actions\AcceptAgencyAction;
use Modules\AgencyApp\Actions\RefuseAgencyAction;
use App\Admin\Controllers\MainController;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\Agency;
use App\Services\AppFeatureService;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;

class RequestAgencyController extends MainController
{
    use \Modules\AgencyApp\Http\Controllers\web\Concerns\AgencyRequestScreen;

    public $permission_name = 'request-agencies';

    public function __construct()
    {
        (new AppFeatureService)->validateStatusEnable("agencies");
    }

    public function index(Content $content)
    {
        $app_feature = \Cache::get('host_agency');
        if (!($app_feature == '1' || $app_feature == 1)) {
            admin_error(__('Agency Feature is Disabled, Contact the administration'));

            return redirect()->back();
        }

        return parent::index($content
            ->title(trans('Request agencies'))
            ->body($this->grid()));
    }

    /**
     * Show interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(trans('Request agencies'))
            ->body($this->detail($id)));
    }

    /**
     * Edit interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function edit($id, Content $content)
    {
        return parent::edit($id, $content
            ->title(trans('Request agencies'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('Request agencies'))
            ->body($this->form()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new Agency());
        $countryID = Common::filteredAreaIds();

        $grid->model()->with([
            'additionalInfo.user.profile',
            'owner.profile:user_id,avatar',
            'owner.country',
            'owner.senderLevel',
            'owner.receiverLevel',
        ])->where('status', 0)
            ->when($countryID, fn($q) => $q->whereIn('country_id', $countryID))
            ->orderByDesc("id")->whereHas('additionalInfo', function ($query) {
                $query->where('status', 0);
            });
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('owner.uid', __('uid'));
            });
            // the staff bell row of a new request (agency_request) opens this screen with ?id=<agency>: that request alone
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('id', __('Id'));
            });
        });
        $grid->column('id', __('Id'));

        $grid->column('owner.name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->owner);
        });

        $grid->column('name', __('agency'))->display(function () {
            $name = e(@$this->name ?? '');
            $path = @$this->img;
            $defaultImage = asset("images/icon-agency.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            // Check if the image exists
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            $image = handleShowImageWithTypes($this->id, $url, 40, 40);

            return "
            <div style='display: flex; align-items: center; gap: 10px;'>
                $image
                <span>$name</span>
            </div>
        ";
        });
        $grid->column('phone', __('whats app'));
        $grid->column('additionalInfo.country', __('country'));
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

        $grid->column('additionalInfo.salary', __('earnings'))->display(function ($salary) {
            $image = asset('images/dollar.jpg'); // Adjust path as needed
            return "<div style='display: flex; align-items: center; '>

                        <span>{$salary}</span>
                          <img src='{$image}' alt='USD' width='20' height='20'>
                    </div>";
        });
        $grid->column('additionalInfo.host', __('host'));
        $grid->column('additionalInfo.user.name', __('The user ID that referred you to us'))->display(function ($name) {
            $uid = e(@$this->additionalInfo->user->uid);
            $path = \App\Support\Avatar::of($this?->additionalInfo->user);
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            // Check if the image exists
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            $image = handleShowImageWithTypes($this->id, $url, 40, 40);
            $showUrl =  ($this->additionalInfo->user) ? url("admin/users/{$this->additionalInfo->user->id}") : 0;
            $name = e($name);
            return "
                <div style='display: flex; align-items: center; gap: 10px;'>
                    $image
                    <div>
                       <a href='{$showUrl}' style='text-decoration: none; color: inherit; display: flex; align-items: center; gap: 10px;'>
                         <span style='text-decoration: underline; cursor: pointer;'>$name</span>
                        </a>
                        <span style='color: var(--text-muted); font-size: smaller;'>UID: $uid</span>
                    </div>
                </div>
            ";
        });
        $grid->column('additionalInfo.history_app_info', __('The platform you worked on'));
        $grid->actions(function ($actions) {
            $model = $actions->row;
            $actions->disableEdit();
            $actions->disableView();
            $actions->disableDelete();
            // The slug these two checked -- 'browse-' . 'accept-agency' -- has no
            // row in admin_permissions and never had one. PermissionTypeSeeder:766
            // declares the decision rights as additional entries of the
            // request-agencies key, and the builder (PermissionTypeSeeder:1643)
            // spells an additional as "{$extra}-{$perm['key']}", i.e.
            // accept-agency-request-agencies / refuse-agency-request-agencies.
            // Measured on a seeded database: those two slugs exist (ids 1289/1290,
            // permission_types.type = 'admin'), 'browse-accept-agency' does not
            // exist at all.
            //
            // HasPermissions::can() is fail-closed on an unknown slug, so both
            // buttons rendered for the wildcard / administrator and for nobody
            // else -- a right the role editor offers on this portal could not
            // actually switch anything on.
            //
            // This correction cannot take the buttons away from anyone: the set
            // that passed the dead check is exactly {administrator, holders of
            // '*'}, and both still pass here, so the new set is a superset. It
            // only makes the seeded right effective for whoever is granted it.
            //
            // Note this hides a button, not an endpoint. Both actions are posted
            // to _handle_action_, which resolves the action class out of the
            // request body and never reaches this controller, so the decision
            // that counts is the one inside the action's handle(). Today that is
            // Concerns\ScopesAgencyActions (tenancy) and no permission -- see
            // Modules/AgencyApp/Tests/Feature/Rbac/AgencyActionsRequirePermissionTest.php for why a
            // permission gate cannot be added there yet.
            if (Admin::user()->can('accept-agency-request-agencies') || Admin::user()->can('*')) {
                $actions->add(new AcceptAgencyAction($model->id));
            }
            if (Admin::user()->can('refuse-agency-request-agencies') || Admin::user()->can('*')) {
                $actions->add(new RefuseAgencyAction($model->id));
            }
        });
        $grid->disableCreateButton();

        $grid->tools(function (Grid\Tools $tools) {
            if (Admin::user()->can('browse-' . 'request-agency-history') || Admin::user()->can('*')) {
                $url = '/admin/request-agencies-filteration';
                $button = '<a href="' . $url . '" class="btn btn-sm btn-success"><i class="fa fa-go"></i>&nbsp;&nbsp;' . __("agencyapp::admin.history") . '</a>';
                $tools->append($button);
            }
        });

        return $grid;
    }

}
