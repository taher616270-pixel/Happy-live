<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Support\Auth\AuthMethodRegistry;
use Encore\Admin\Facades\Admin;
use Modules\AdvancedLogin\Contracts\HasSetupGuide;

/** Third Party > a sign-in method's tab: the test of the connection with the saved keys (the keys themselves are saved by the third-party settings saver). */
class LoginMethodSetupController extends MainController
{
    public $permission_name = 'settings';

    public function test(string $type)
    {
        // a plain 403, not Permission::check(): that one answers with a page and exit(), which a POST that reaches an outside service must not depend on
        $user = Admin::user();
        abort_unless($user !== null && ($user->can('*') || $user->can('edit-' . $this->permission_name)), 403);

        $method = collect(app(AuthMethodRegistry::class)->available())->first(fn ($m): bool => $m->type() === $type && $m instanceof HasSetupGuide);
        abort_if($method === null, 404);

        $variant = is_string(request()->input('variant')) ? request()->input('variant') : null;
        $guide = $method->setupGuide($variant);
        $result = $method->testConnection($variant);
        $result['ok'] ? admin_success($guide['title'], e($result['message'])) : admin_error($guide['title'], e($result['message']));

        return redirect(admin_url('third-party-settings') . '?svc=tp-' . $guide['tab']);
    }
}
