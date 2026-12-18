<?php

namespace Tests\Feature\Rbac\Fixtures;

use Encore\Admin\Actions\Action;
use Illuminate\Http\Request;

abstract class BaseAuthorizingAction extends Action
{
    public function authorize($user, $model = null): bool
    {
        return false;
    }

    public function handle(Request $request)
    {
        return $this->response()->success('ran');
    }
}
