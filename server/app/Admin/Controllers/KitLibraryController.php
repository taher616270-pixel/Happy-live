<?php

namespace App\Admin\Controllers;

use App\Admin\Support\KitLibrary;
use App\Http\Controllers\Controller;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;

/**
 * Kit Library (Dashboard Elements): every piece of the panel UI kit drawn live, light and dark, with when to use it, the code to copy and the
 * screens that use it, plus the tokens (colours, type, space, shadows) as a table. For the platform administrator only: AdminRbacGuard::OPS_SUPER_ONLY
 * holds the path 'kit-library', so every other staff account is answered 403 before this class runs; the check below is the second lock.
 */
class KitLibraryController extends Controller
{
    public function index(Content $content)
    {
        abort_unless(Admin::user()?->can('*'), 403, __('admin.deny'));

        return $content
            ->title(__('Kit Library (Dashboard Elements)'))
            ->body(view('admin.kit_library', [
                'groups' => collect(KitLibrary::entries())->groupBy('group'),
                'usage' => KitLibrary::usage(),
                'tokens' => KitLibrary::tokens(),
            ]));
    }
}
