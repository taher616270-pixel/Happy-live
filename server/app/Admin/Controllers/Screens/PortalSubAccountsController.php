<?php

namespace App\Admin\Controllers\Screens;

use App\Support\Scope\PortalScope;
use App\Traits\AdminTraits\ManagesAdminUserResource;
use App\Traits\AdminTraits\ManagesPortalSubAccounts;
use Encore\Admin\Layout\Content;

/**
 * The "sub accounts" screen (auth-users) of the scoped portals: one class. The grid and the form are
 * PortalEncorUsersController's; the reads' scope (the tree root), the writes and the edit modal's two endpoints are the traits'
 * (ManagesAdminUserResource, ManagesPortalSubAccounts). Every portal page behaves the same, so what a
 * portal still differs in is data, answered by the portal's own subclass (the scoped features): the model of a sub
 * account, the flag its linked app user holds while it holds the account, and the areas that user may live in. This class names none
 * of their models.
 *
 * A portal may have an account profile page (portalProfile()); it answers 404 on any portal that has none, so it is not reachable through
 * the wrong door. The screen deletes through destroy() only.
 */
abstract class PortalSubAccountsController extends PortalEncorUsersController
{
    use ManagesAdminUserResource;
    use ManagesPortalSubAccounts;

    protected $model;

    public $permission_name = 'auth-users';

    protected function scopeRootId(): ?int
    {
        return PortalScope::current()->rootAdminId();
    }

    protected function subAdminType(): string
    {
        return $this->subAccountType();
    }

    // -------------------------------------------------------------- portals with a profile page

    public function showProfile($id, Content $content)
    {
        return $content
            ->title(__($this->title))
            ->body($this->profile($id));
    }

    public function profile($id)
    {
        return $this->portalProfile($id);
    }

    /** The profile page of one sub account: only a portal that has such a page implements it; any other answers 404. */
    protected function portalProfile($id)
    {
        abort(404);
    }

}
