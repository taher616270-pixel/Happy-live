<?php

namespace Modules\GuardProbe\Actions;

use Encore\Admin\Actions\Action;
use Illuminate\Http\Request;

/** An action of a feature module, loaded by hand by the test (the folder it names exists only in a temp dir). */
final class GuardProbeAction extends Action
{
    public static int $ran = 0;

    public function handle(Request $request)
    {
        self::$ran++;

        return $this->response()->success('ran');
    }
}
