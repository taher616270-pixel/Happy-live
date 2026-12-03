<?php

namespace Modules\Banners\Admin\Controllers;

use Carbon\Carbon;
use Modules\Banners\Entities\BannerRequest;
use Encore\Admin\Controllers\AdminController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Encore\Admin\Layout\Content;
use Modules\Banners\Services\BannerPlacementNotApplied;
use Modules\Banners\Services\BannerRequestDecisions;


class BannerRequestController extends AdminController
{
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'Banner Requests';
    public $permission_name = 'country-banners';

    protected function title()
    {
        return __('Banner Requests');
    }

    public static function statusBadge(string $status): string
    {
        return match ($status) {
            'pending' => \App\Admin\Grid\KitCell::badge(__('Pending'), 'warning'),
            'approved' => \App\Admin\Grid\KitCell::badge(__('Approved'), 'success'),
            'rejected' => \App\Admin\Grid\KitCell::badge(__('Rejected'), 'danger'),
            default => e($status),
        };
    }

    public function index(Content $content)
    {
        return parent::index(
            $content
                ->title(__('Banner Requests'))
            // ->body($this->grid())
        );
    }
    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $itemNotification = request('itemNotification');
        $grid = new Grid(new BannerRequest());
        $grid->model()->when($itemNotification, function ($query, $itemNotification) {
            $query->where('id', $itemNotification);
        });
        $countryID = session('filter_country_id');
        $grid->model()
            ->when($countryID, fn($q) => $q->whereHas('requester', fn($q) => $q->where('country_id', $countryID)))
            ->with(['requester', 'homeCarousel:home_carousel_id.img'])->latest();
        $grid->column('id', __('ID'));

        $grid->column('requester.email', __('Country'))->display(function ($name) {
            if (!$this->requester) {
                return __('Unknown');
            }
            if (request()->filled('_export_')) {
                return $name;
            }

            return \Illuminate\Support\Facades\Blade::render(
                '<x-panel.user-cell :user="$user" :href="$href" :uid="$uid" />',
                ['user' => $this->requester, 'href' => $this->requester ? url("admin/country-users/{$this->requester->id}") : null, 'uid' => $this->user_id]
            );
        });

        // Banner Image
        $grid->column('homeCarousel.img', __('img'))->display(function ($img) {
            $url = $img ? getImagePath($img) : null;

            return $url ? \App\Admin\Support\GridImage::product($url, $this->id, \App\Admin\Support\GridImage::KIND_IMAGE, \App\Admin\Support\GridImage::SIZE_LG) : \App\Admin\Grid\KitCell::trunc(null);
        });


        $grid->column('coins_deducted', __('Coins Deducted'));
        $grid->column('status', __('Status'))->display(fn ($status) => self::statusBadge((string) $status));

        $places = \Modules\Banners\Support\Placements::labels();
        $grid->column('notes', __('Type'))->display(fn ($value) => $places[preg_replace('/^display_/', '', (string) $value)] ?? $value);
        $grid->column('hours', __('hours'));
        $grid->column('created_at', __('Created At'))
            ->display(function ($createdAt) {
                return Carbon::parse($createdAt)->format('d/m/Y H:i');
            });

        // Actions
        if (Admin::user()->can('reject-switch-' . $this->permission_name) || Admin::user()->can('approve-switch-' . $this->permission_name) || Admin::user()->can('*')) {
            $grid->column('actions', __('Actions'))->display(function () {
                $approveUrl = route('admin.country-banner.approve', $this->id);
                $rejectUrl  = route('admin.country-banner.reject', $this->id);

                if ($this->status !== 'pending') {
                    return BannerRequestController::statusBadge((string) $this->status);
                }
                $approveText = __('Approved');
                $rejectText  = __('Reject');

                return \Illuminate\Support\Facades\Blade::render(<<<'BLADE'
<x-panel.button size="sm" variant="primary" icon="fa fa-check" class="approve-btn" :data-url="$approveUrl">{{ $approveText }}</x-panel.button>
<x-panel.button size="sm" variant="danger" icon="fa fa-times" class="reject-btn" :data-url="$rejectUrl">{{ $rejectText }}</x-panel.button>
BLADE, compact('approveUrl', 'rejectUrl', 'approveText', 'rejectText'));
            });
        }

        $words = array_map(fn ($text) => __($text), [
            'approve' => 'Are you sure you want to approve this request?',
            'reject' => 'Are you sure you want to reject this request?',
            'yes' => 'Yes',
            'cancel' => 'Cancel',
            'success' => 'Action completed successfully!',
            'error' => 'An error occurred during the operation',
            'processing' => 'Processing...',
            'errorTitle' => 'Error',
        ]);

        $grid->tools(function ($tools) use ($words) {
            $tools->append(view('banners::scriptConfig', ['id' => 'banners-request-config', 'translations' => $words])->render());
        });
        $grid->disableActions();
        $grid->disableCreation();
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
        Permission::check('show-' . $this->permission_name);
        $this->authorizeBannerRequestForPortal($id);

        $show = new Show(BannerRequest::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('user_id', __('User id'));
        $show->field('home_carousel_id', __('Home carousel id'));
        $show->field('coins_deducted', __('Coins deducted'));
        $show->field('status', __('Status'));
        $show->field('notes', __('Notes'));
        $show->field('created_at', __('Created at'));
        $show->field('updated_at', __('Updated at'));

        return $show;
    }

    /**
     * This screen had no Permission::check at all (it extends the vendor
     * AdminController directly, not the app's MainController, so show()
     * never got the app's default gate) and no scope check - reachable at
     * GET /admin/country-banner-requests/{id} by any authenticated employee,
     * leaking coins_deducted for a request belonging to any country.
     *
     * Scope mirrors grid()'s own ->when($countryID, ...) exactly: when the
     * /admin 'preview.country' session value is set, restrict to that
     * country; when it is not set, grid() itself is unrestricted today (an
     * existing product choice for the central console, not something to
     * silently narrow here).
     */
    protected function authorizeBannerRequestForPortal($id): void
    {
        $countryID = session('filter_country_id');

        $inScope = BannerRequest::where('id', $id)
            ->when($countryID, function ($q) use ($countryID) {
                $q->whereHas('requester', function ($q) use ($countryID) {
                    $q->where('country_id', $countryID);
                });
            })
            ->exists();

        if (!$inScope) {
            abort(404, __('Banner request not found'));
        }
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        // nothing here is typed in: a request is filed and paid for by a country and decided with approve()/reject(). A form that wrote
        // user_id, coins_deducted or status could make a request out of nothing, or put a rejected one back to pending, and the next
        // rejection would pay out coins nobody paid.
        $form = new Form(new BannerRequest());
        $form->display('user_id', __('User id'));
        $form->display('home_carousel_id', __('Home carousel id'));
        $form->display('coins_deducted', __('Coins deducted'));
        $form->display('status', __('Status'));
        $form->display('notes', __('Notes'));
        $form->disableSubmit();
        $form->disableReset();

        return $form;
    }

    public function store()
    {
        abort(404);
    }

    public function update($id)
    {
        abort(404);
    }

    public function create(Content $content)
    {
        abort(404);
    }

    public function edit($id, Content $content)
    {
        abort(404);
    }

    public function approve($id)
    {
        Permission::check('edit-' . $this->permission_name);

        // First decider wins, decided under lock with the status flip; what the requester is told is a listener's, after the commit.
        try {
            $request = app(BannerRequestDecisions::class)->approve((int) $id, (int) auth()->id(), (string) auth()->user()->name);
        } catch (BannerPlacementNotApplied) {
            return response()->json([
                'success' => false,
                'message' => __('The banner could not be put on show: the request was rejected.'),
            ], 422);
        }

        if (!$request) {
            return response()->json([
                'success' => false,
                'message' => __('This request has already been processed.'),
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => __('Banner approved successfully'),
        ]);
    }

    public function reject($id)
    {
        Permission::check('edit-' . $this->permission_name);

        // Only a PENDING request can be rejected, once (a replay or a reject after an approve is a 409). The coins the requester paid
        // are not given back, here or anywhere (owner 2026-11-12): Banners fires BannerRequestRejected after the commit, for the record.
        $request = app(BannerRequestDecisions::class)->reject((int) $id, (int) auth()->id(), (string) auth()->user()->name);

        if (!$request) {
            return response()->json([
                'success' => false,
                'message' => __('This request has already been processed.'),
            ], 409);
        }

        return response()->json(['success' => true, 'message' => __('Banner rejected successfully')]);
    }
}
