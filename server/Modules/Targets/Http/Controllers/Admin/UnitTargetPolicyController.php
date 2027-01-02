<?php

namespace Modules\Targets\Http\Controllers\Admin;

use App\Admin\Controllers\MainController;
use App\Admin\Support\PanelActor;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Layout\Content;

/**
 * The old unit screen (admin/unit-target: its version grid, its form and its switch), retired with the target pages (the
 * system is chosen on one page, the unit priced on its own, in percentages of its value at the coin price). It was a second writer next
 * to them - a unit price in dollars with no 100% rule, and a system switch - so its URLs answer and write nothing: a visit lands on the
 * units page, a post is refused there (the price) or on the system page (the switch). Its routes stay so an old bookmark or form lands.
 */
class UnitTargetPolicyController extends MainController
{
    public $permission_name = '';

    /** the target pages' permissions (the Targets'): a visit needs the first, a post the second */
    public const BROWSE = 'agencies.browse-target-settings';

    public const EDIT = 'agencies.edit-target-settings';

    public function index(Content $content)
    {
        $this->requirePlatformAdmin();
        Permission::check(self::BROWSE);

        return redirect(admin_url('agency-target-units'));
    }

    public function create(Content $content)
    {
        $this->requirePlatformAdmin();
        Permission::check(self::BROWSE);

        return redirect(admin_url('agency-target-units'));
    }

    /** the old price form: nothing is written; the unit is priced on the units page */
    public function store()
    {
        $this->requirePlatformAdmin();
        Permission::check(self::EDIT);

        return redirect(admin_url('agency-target-units'))->withErrors(['form' => __('agency_target_old_unit_screen_gone')]);
    }

    /** the old switch: nothing is switched; the system is chosen on the system page */
    public function switchSystem()
    {
        $this->requirePlatformAdmin();
        Permission::check(self::EDIT);

        return redirect(admin_url('agency-target-system'))->withErrors(['form' => __('agency_target_old_switch_gone')]);
    }

    private function requirePlatformAdmin(): void
    {
        if (! PanelActor::isPlatformAdmin()) {
            abort(403, 'Only platform administrators may read or change the unit target policy.');
        }
    }
}
