<?php


namespace Modules\Wallet\Support;


use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Show;

final class ActorShow
{
    /** charges.*_type tokens whose paired id is an admin_users.id. */
    private const CHARGE_PANEL_TYPES = [
        'dash', 'admin', 'bd',
        'region', 'sub_region', 'country', 'sub_country',
        'shipping_super_admin',
    ];

    /** charges.*_type tokens whose paired id is a users.id. */
    private const CHARGE_APP_TYPES = ['user', 'app', 'host'];

    /** charges.*_type tokens whose paired id is an agencies.id. */
    private const CHARGE_AGENCY_TYPES = ['agency', 'host_agency', 'shipping_agency'];

    public static function getUserShow($id){

        $user = ChargeActors::user($id);
        if (!$user){
            return null;
        }
        $show = new Show($user);
        $show->setResource ('/admin/users');

        $show->field('id', __('Id'));
        $show->field ('avatar',__('image'))->image ('',200);
        $show->field('name', __('Name'));
        $show->field('flag', __('country'))->image ('',50);
        $show->field('email', __('Email'));
        $show->field('coin_balance', __('coins'));
        $show->field('diamond_balance', __('diamonds'));
        $show->field('is_host', __('is host'))->using (
            [
                0=>__ ('not host'),
                1=>__('host')
            ]
        );
        $show->field ('agency_id',__ ('agency id'));
        $show->panel()
            ->tools(function ($tools) {
                $tools->disableEdit();
                $tools->disableList();
                $tools->disableDelete();
            });



        return $show;
    }

    public static function getAgencyShow($id){
        $agency = ChargeActors::agency($id);
        if (!$agency){
            return null;
        }
        $show = new Show($agency);
        $show->setResource ('/admin/agencies');

        $show->id('ID');
        $show->field('owner_id',__('owner id'));//->link ('/public/admin/auth/users/'.$show->getModel ()->owner_id);
        $show->field('name',__ ('name'));
        $show->field('notice',__ ('notice'));
        $show->field('status',__('status'))->using (
            [
                0=>__ ('unActive'),
                1=>__ ('Active'),
            ]
        );
        $show->field('phone',__ ('phone'));
        $show->field('url',__ ('url'));
        $show->field('img',__ ('image'))->image ('',200);
        $show->field('contents',__ ('contents'));
        $show->panel()
            ->tools(function ($tools) {
                $tools->disableEdit();
                $tools->disableList();
                $tools->disableDelete();
            });

        return $show;
    }

    /**
     * A PANEL account, by admin_users.id.
     *
     * The argument is an admin_users.id and nothing else. It is NOT a users.id:
     * users and admin_users are two independent auto-increments over the same
     * numeric range (1..104664 in our data), and the bridge between them is
     * admin_users.app_id -- see AuthorizesAgencyAccess::isAppAdmin(), which is
     * the single place allowed to cross from an app account to a panel one.
     *
     * Handing this a users.id is the bug that was closed in 1c0fe00 and 7d87097
     * and that the two Charge grids were still committing: on a collision it
     * renders a stranger's panel e-mail, roles and permissions, and with no
     * collision it renders nothing at all. Callers that hold an id whose space
     * depends on a stored type token must go through getChargeActorShow().
     */
    public static function getAdminShow($id){
        $admin = ChargeActors::admin($id);
        if (!$admin){
            return null;
        }
        $show = new Show($admin);
        $show->setResource ('admin/auth/users');
        $show->field('id', 'ID');
        $show->field('avatar', trans('admin.avatar'))->image ('',200);
        $show->field('email', __('Email'));
        $show->field('name', trans('admin.name'));
        $show->field('roles', trans('admin.roles'))->as(function ($roles) {
            return $roles?->pluck('name');
        })->label();
        $show->field('permissions', trans('admin.permissions'))->as(function ($permission) {
            return $permission?->pluck('name');
        })->label();
        $show->panel()
            ->tools(function ($tools) {
                $tools->disableEdit();
                $tools->disableList();
                $tools->disableDelete();
            });

        return $show;
    }


    public static function getusersShow($id){
        $admin = User::find($id);
        if (!$admin){
            return null;
        }
        $show = new Show($admin);
        $show->setResource ('admin/auth/users');
        $show->field('id', 'ID');
        $show->field('avatar', trans('admin.avatar'))->image ('',200);
        $show->field('email', __('Email'));
        $show->field('name', trans('admin.name'));
        $show->field('roles', trans('admin.roles'))->as(function ($roles) {
            return $roles?->pluck('name');
        })->label();
        $show->field('permissions', trans('admin.permissions'))->as(function ($permission) {
            return $permission?->pluck('name');
        })->label();
        $show->panel()
            ->tools(function ($tools) {
                $tools->disableEdit();
                $tools->disableList();
                $tools->disableDelete();
            });

        return $show;
    }

    /**
     * charges.charger_id / charges.user_id resolve into THREE different tables,
     * and the only thing that says which is the paired *_type token.
     *
     * The mapping below is the set of tokens the writers produce (`'app'` is never stored):
     *
     *   admin_users.id  'dash'   UsersChargeAction / ChargeAction2 / ChargesHistory
     *                            / UsersChargeController / ShippingAgencyCoinsEngine
     *                   'admin'  chargUsersSleemController
     *                   'bd'     Bd\WalletController  (Bd is an admin_users row)
     *                   region / country / sub_* / shipping_super_admin
     *                            AdminRegionChargeController, EntityWalletService
     *                            (all of these are admin_users rows too)
     *   users.id        'user'   UsersChargeAction, ReturnChargeAction (retired )
     *                   'host', 'app', and the bare integers 0..3 that
     *                            chargUsersSleemController copies out of
     *                            users.type_user
     *   agencies.id     'agency' ChargeAction2, ShippingAgencyCoinsEngine
     *                            (ShippingAgency and Agency are the same table)
     *                   'host_agency', 'shipping_agency'
     *
     * An unknown token renders nothing. Guessing a table for it is how a money
     * screen ends up attributing a charge to a person who had no part in it.
     */
    public static function getChargeActorShow($id, $type)
    {
        if (!$id) {
            return null;
        }

        $token = is_string($type) ? strtolower(trim($type)) : $type;

        // users.type_user leaks into this column as an integer; those rows are
        // app users.
        if (is_numeric($token)) {
            return self::getUserShow($id);
        }

        if (in_array($token, self::CHARGE_PANEL_TYPES, true)) {
            return self::getAdminShow($id);
        }

        if (in_array($token, self::CHARGE_APP_TYPES, true)) {
            return self::getUserShow($id);
        }

        if (in_array($token, self::CHARGE_AGENCY_TYPES, true)) {
            return self::getAgencyShow($id);
        }

        return null;
    }
}
