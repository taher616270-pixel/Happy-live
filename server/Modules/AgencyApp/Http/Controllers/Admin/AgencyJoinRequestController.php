<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use Encore\Admin\Auth\Permission;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use App\Models\Admin;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use App\Models\User;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\MessageBag;
use App\Admin\Controllers\MainController;

class AgencyJoinRequestController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    use HasResourceActions;
    public $permission_name = 'agencies-join-requests';

    public function update($id)
    {

        if (request('_edit_inline') == "true") {
            if (request('status')) {
                request()->request->add(['change_status_admin_id' => Auth::id()]);
            }
        }
        return $this->form()->update($id);
    }

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Join To Agency Requests'))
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
            ->title(trans('Join To Agency Requests'))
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
            ->title(trans('Join To Agency Requests'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('Join To Agency Requests'))
            ->body($this->form()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {

        $grid = new Grid(new AgencyJoinRequest);
        $countryID = Common::filteredAreaIds();

        $grid->model()
            ->with([
                'user:id,name,uid,phone,country_id,sender_level,received_level',
                'user.profile:user_id,avatar',
                'user.country',
                'user.senderLevel',
                'user.receiverLevel',
                'agency:id,name,img,country_id'
            ])
            ->when($countryID, fn($q) =>
            $q->where(function ($q) use ($countryID) {
                $q->whereHas('user', fn($q) => $q->whereIn('country_id', $countryID))
                    ->orWhereHas('agency', fn($q) => $q->whereIn('country_id', $countryID));
            }))
            ->orderByDesc('id');
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();

            $filter->where(function ($query) {
                $query->whereHas('user', function ($q) {
                    $q->where('uid', 'like', '%' . $this->input . '%');
                });
            }, __('uid'), 'text')->placeholder(__('Enter UID'))->default('');

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('status', __('status'))->select([0 => __('pending'), 1 => __('accepted'), 2 => __('denied')]);
            });
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('agency.id', __('agency id'));
            });
        });

        $grid->id(__('ID'));

        $grid->column('name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->user);
        });
        // App\Models\Admin is imported above and shadows the facade, so call
        // the facade explicitly (Admin::style on the model = BadMethodCall 500).

        $grid->column('agency.name', __('Agency'))
            ->display(function ($name) {
                $path = @$this->agency->img ?? '';
                $defaultImage = asset("images/icon-agency.jpg");
                $url = $path ? (getImagePath($path) ?? $defaultImage) : $defaultImage;
                $image = "<img src='" . e($url) . "' onerror=\"this.onerror=null;this.src='" . e($defaultImage) . "'\" style='height:40px; width:40px; border-radius:50%; object-fit:cover;' />";
                $showUrl = $this->agency ? url("admin/agencies/profile/{$this->agency->id}") : '#';

                $name = e($name);
                return "
                <div style='display: flex; align-items: center; gap: 10px;'>
                    <a href='{$showUrl}' style='text-decoration: none; color: inherit; display: flex; align-items: center; gap: 10px;'>
                    $image
                    <span>$name</span>
                </div>
            ";
            });
        $grid->column('user.phone', __('whatsapp'))->display(function ($number) {
            if (!$number) return '-';

            $iconUrl = asset('images/whatsapp.png'); // Adjust the path based on your actual file location

            // Return an image with a WhatsApp link
            $number = e($number);
            return "<div style='display: flex; align-items: center; '>

                <span>{$number} </span>

                  <img src='{$iconUrl}' alt='USD' width='20' height='20' style='margin-left:3px; filter: invert(1);'>
            </div>";
        });
        $grid->column('status', __('status'))->display(function ($status) {
            $statuses = [
                0 => ['label' => __('pending'), 'color' => 'orange'],
                1 => ['label' => __('accepted'), 'color' => 'green'],
                2 => ['label' => __('denied'), 'color' => 'red'],
            ];

            $badgeColor = $statuses[$status]['color'] ?? 'orange';
            $statusLabel = $statuses[$status]['label'] ?? __('pending');

            return "<span style='display: inline-block; padding: 5px 10px; color: var(--on-accent); background-color: $badgeColor; border-radius: 5px;'>
                        $statusLabel
                    </span>";
        });
        $grid->column('change_status_admin_id', __('Change Status Admin'))
            ->display(function () {
                $adminId = $this->change_status_admin_id;
                if (!$adminId) return '-';

                // change_status_admin_id is an admin_users.id and only ever
                // that: its two writers are this controller's update() and the
                // AgencyControllers twin's, both Auth::id(), and inside the
                // panel AuthenticateWeb pins auth.defaults.guard to 'admin'
                // (AuthenticateWeb.php:167). The app-side decision path,
                // AgencyService::requestAction(), never writes the column.
                //
                // The `?? User::find($adminId)` that used to close this line
                // therefore resolved an admin_users.id against users -- the two
                // tables auto-increment independently over the same range -- and
                // it fired exactly when the panel row was gone, naming an
                // unrelated app user, avatar and uid included, as the person
                // who accepted the request. An unresolvable id now prints as
                // itself: the audit value is kept and nobody is accused of a
                // decision they did not make.
                $admin = Admin::find($adminId);
                if (!$admin) return '#' . e((string) $adminId);

                $name = $admin->name ?? 'Unknown';
                $uid = $admin->uid ?? 'N/A';
                $path = \App\Support\Avatar::of($admin) ?? @$admin->avatar ?? '';
                $defaultImage = asset("images/businessman-icon.jpg");
                $url = $path ? (getImagePath($path) ?? $defaultImage) : $defaultImage;
                $image = "<img src='" . e($url) . "' onerror=\"this.onerror=null;this.src='" . e($defaultImage) . "'\" style='height:40px; width:40px; border-radius:50%; object-fit:cover;' />";
                $type = self::userTypeLabel(@$admin?->type_user ?? '') ?: 'Unknown Type';

                return "
        <div style='display: flex; align-items: center; gap: 10px;'>
            $image
            <div>
                <strong>$name</strong><br>
                <span style='color: var(--text-muted); font-size: smaller;'>$type</span>
            </div>
        </div>
        ";
            });

        $grid->column('created_at', trans('time'))->diffForHumans();
        // $grid->column('created_at', __('Created at'))->display(function ($date) {
        //     return Carbon::parse($date)->format('Y-m-d H:i:s');
        // });
        $this->extendGrid($grid);

        $grid->disableCreateButton();
        $grid->disableExport();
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
        $show = new Show(AgencyJoinRequest::findOrFail($id));

        $this->extendShow($show);

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {

        $form = new Form(new AgencyJoinRequest);
        $this->disableFormTools($form);

        $form->display(__('ID'));
        $form->text('user_id', __('user id'));
        $form->text('agency_id', __('agency id'));
        // a new request is always pending: it is accepted by an edit like any other (the coordinator, 11-13: acceptance goes one way)
        if ($form->isEditing()) {
            $form->select('status', __('status'))->options(
                [
                    0 => __('pending'),
                    1 => __('accepted'),
                    2 => __('denied')
                ]
            );
        }
        $form->hidden('change_status_admin_id', 'change_status_admin_id');
        $form->display(trans('admin.created_at'));
        $form->display(trans('admin.updated_at'));
        $form->saving(function (Form $form) {

            // the status, user and agency this save WRITES: the posted ones (the model still holds the old ones here). It read the old status,
            // so accepting a pending request of a user already in another agency answered 200 and moved him (Youssef 11-12); moving a member
            // between agencies is ChangeUsersAgencyAction's, never an acceptance
            if (! $form->model()->exists) {
                // a create writes a pending request (the form has no status field, so a posted one is never written: the column's 0); a
                // posted status=1 must not run the acceptance below either
                return;
            }
            $status = request()->has('status') ? (string) request('status') : (string) $form->model()->status;
            if ($status === '1') {
                $user_id = request()->has('user_id') ? request('user_id') : $form->model()->user_id;
                $agency_id = (int) (request()->has('agency_id') ? request('agency_id') : $form->model()->agency_id);
                $user = \App\Support\Ids::one($user_id) === null ? null : User::query()->whereKey(\App\Support\Ids::one($user_id))->first();
                // a request whose user is gone is refused like one of a user already in another agency (the guard of the agency panel copy, removed in 1.7.22)
                if (!$user || (\Modules\AgencyApp\Observers\AgencyJoinRequestObserver::inAnotherAgency($user, $agency_id))) {
                    $error = new MessageBag(
                        [
                            'title'   => 'forbidden',
                            'message' => 'user already in agency',
                        ]
                    );
                    return back()->with(compact('error'));
                }
                // UserCommon::userVip($user,'agency-join-dash');

                $user_id = (int) $user->id;
                $checkAgencyUser = UsersJoinedAgency::where([
                    'user_id' => $user_id,
                    'agency_id' => $agency_id,
                    'type' => 2,
                ])->where('leave_date', null)->exists();
                if (!$checkAgencyUser) {
                    UsersJoinedAgency::create([
                        'user_id' => $user_id,
                        'agency_id' => $agency_id,
                        'type' => 2,
                        'join_date' => now(),
                        'status' => 'Joined'
                    ]);
                }

                // the acceptance moves him when the request is saved (AgencyJoinRequestObserver::updating, through the membership, which
                // writes his label from his roles): users.type_user is not written here
            }
        });

        return $form;
    }
    /** the label of an app user's type_user (0 user .. 5 admin); anything else is shown as stored */
    private static function userTypeLabel($type): string
    {
        return match ((string) $type) {
            '0' => __('User'),
            '1' => __('Host'),
            '2' => __('Host Agent'),
            '3' => __('Shipping Agent'),
            '4' => __('Resort & Shipping Agent'),
            '5' => __('Admin'),
            default => (string) $type,
        };
    }
}
