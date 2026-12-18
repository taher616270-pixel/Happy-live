<?php

namespace Tests\Feature\Rbac\Fixtures;

use Encore\Admin\Actions\Action;
use Illuminate\Http\Request;

/** The same registration, but the class asks for itself: the answer of authorize() is the answer. */
final class NullWithAuthorizeAction extends Action
{
    public static bool $allow = false;

    public function authorize($user, $model = null): bool
    {
        return self::$allow;
    }

    public function handle(Request $request)
    {
        return $this->response()->success('ran');
    }
}
