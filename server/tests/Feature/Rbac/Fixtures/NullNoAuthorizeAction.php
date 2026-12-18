<?php

namespace Tests\Feature\Rbac\Fixtures;

use Encore\Admin\Actions\Action;
use Illuminate\Http\Request;

/** An action a feature registers with no permission list and that asks nobody: the vendor lets such an action run for any signed-in admin. */
final class NullNoAuthorizeAction extends Action
{
    public function handle(Request $request)
    {
        return $this->response()->success('ran');
    }
}
