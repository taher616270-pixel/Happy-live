<?php

declare(strict_types=1);

namespace Modules\Vip\Admin;

use Modules\Vip\Admin\Actions\DeleteUserVipAction;
use App\Models\User;
use Carbon\Carbon;
use Encore\Admin\Grid;
use Illuminate\Http\Request;
use Modules\Vip\Entities\UserVip;

/**
 * The "vips" tab of the panel's user screens (admin/users/{id}, free-users, users-family): the VIP levels the user holds, with the
 * button that removes one. The VIP feature owns it and registers it with the base profile tabs; the screens do not name VIP.
 *
 * The profile page shows the styled table (view `vip::admin.user_vips_tab`, 10 a page, `vip_page`); the free-users and
 * users-family screens show the Encore grid with its delete row action (DeleteUserVipAction, which keeps its own authorize()
 * and its HandleActionRegistry grant: edit-free-users / edit-users-family).
 */
final class UserVipsTab
{
    public const KEY = 'vips';

    public const SURFACE_PROFILE = 'user_profile';

    public static function render(User $user, Request $request, string $surface = self::SURFACE_PROFILE): string
    {
        return $surface === self::SURFACE_PROFILE ? self::profile($user, $request) : self::grid((int) $user->id)->render();
    }

    public static function profile(User $user, Request $request): string
    {
        $userVips = UserVip::where('user_id', $user->id)
            ->paginate(10, ['*'], 'vip_page', max(1, (int) $request->query('vip_page', 1)));

        return view('vip::admin.user_vips_tab', ['userVips' => $userVips])->render();
    }

    public static function grid(int $userId): Grid
    {
        $grid = new Grid(new UserVip());
        $grid->model()->where('user_id', $userId);
        $grid->id('ID');
        $grid->column('user_id', __('user id'));
        $grid->column('level', __('level'));
        $grid->column('expire', __('expire'))->display(function ($row) {
            if ($this->expire) {
                return Carbon::createFromTimestamp($this->expire)->format('Y-m-d H:i:s');
            }
            return __('no time');
        });
        $grid->column('qty', __('qty'));
        $grid->column('total', __('total Price'));
        $grid->actions(function ($actions) {
            $actions->disableDelete();
            $actions->disableEdit();
            $actions->disableView();
            $actions->add(new DeleteUserVipAction());
        });

        $grid->disablePagination();
        $grid->disableCreateButton();
        $grid->disableFilter();
        $grid->disableRowSelector();
        $grid->disableExport();

        return $grid;
    }
}
