<?php

namespace Modules\PaymentGateways\Admin\Controllers\ChargerControllers;

use App\Admin\Controllers\MainController;
use App\Helpers\Common;
use Modules\Wallet\Entities\Charge;
use App\Http\Controllers\Controller;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\AdminController;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Support\Facades\Auth;

class ChargeController extends MainController
{
    use HasResourceActions;

    /**
     * Same gate as ChargesDetailsController, which is the platform-wide view
     * of exactly this surface (the charges table filtered to charger_type
     * 'dash'); this page is that view self-scoped to one operator. Reusing
     * the base rather than minting a new one is deliberate: 'charge' is
     * seeded by PermissionTypeSeeder and by
     * 2026_08_16_130000_seed_missing_admin_permission_gates, and is asserted
     * present by AdminPermissionCoverageTest. A fresh slug would have no row
     * on any live instance, and a gate with no row is a page that silently
     * becomes platform-admin-only - the exact failure this panel has already
     * shipped four times.
     */
    public $permission_name = 'charge';

    public $hiddenColumns = [];

    /**
     * Index interface.
     *
     * parent::index() is what enforces browse-charge. It was extending the
     * vendor AdminController before, which checks nothing, so this page
     * answered to no slug at all.
     *
     * @param Content $content
     * @return Content
     */
    public function index(Content $content)
    {
        return parent::index($content
            ->header(trans('admin.index'))
            ->description(trans('admin.description'))
            ->body($this->grid()));
    }




    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new Charge);
        $grid->model ()->orderByDesc ('id');
        // charger_id alone is not an identity: it is an admin_users id here,
        // but the same column holds users ids (charger_type 'app') and agency
        // ids elsewhere, so admin_users 7 was being shown the charge rows of
        // user 7 and agency 7 - other people's amounts and counterparties.
        // The sibling HomeController::infoBox() counts this operator's charges
        // with charger_type 'dash'; the grid that page links to must select
        // the same rows.
        $grid->model ()->where ('charger_type','dash');
        $grid->model ()->where ('charger_id',@Auth::id ());
        // the two modal columns below open a record for every row: read the page's actors in one query per kind
        $grid->model()->collection(function ($charges) {
            \Modules\Wallet\Support\ChargeActors::prefetch($charges);

            return $charges;
        });
        $grid->id('ID');
        // Was: branch on `charger_type == 'app'`, a token no writer stores, and
        // then test `Admin::where('id', $model->user_id)` -- the RECEIVER's id --
        // before rendering the SENDER. So the operator's own row was blanked on
        // every charge whose receiver did not happen to collide with a panel id.
        // getChargeActorShow() owns the type -> table mapping for both columns.
        $grid->column('charger_id',__('charger id'))->modal ('Charger info',function ($model){
            return \Modules\Wallet\Support\ActorShow::getChargeActorShow($model->charger_id, $model->charger_type);
        });
        $grid->column('charger_type',__ ('charger type'))->using (
            [
                'app'=>__ ('app'),
                'dash'=>__ ('office')
            ]
        );
        // `user_type == 'app'` was never true (writers store 'user', 'agency',
        // or the integer users.type_user), so this column resolved every
        // users.id as an admin_users.id: a colliding panel account's name,
        // roles and permissions printed as the charged user, and the real user
        // never shown when there was no collision.
        $grid->column('user_id',__('user id'))->modal ('User info',function ($model){
            return \Modules\Wallet\Support\ActorShow::getChargeActorShow($model->user_id, $model->user_type);
        });
        $grid->column('user_type',__ ('user type'))->using (
            [
                'app'=>__ ('app'),
                'dash'=>__ ('office')
            ]
        );
        $grid->amount(__('coins'));
//        $grid->amount_type('amount_type');
        $grid->column('created_at',trans('admin.created_at'))->diffForHumans ();
//        $grid->updated_at(trans('admin.updated_at'));
        $grid->disableActions ();
        $grid->disableCreateButton ();
        return $grid;
    }


}
