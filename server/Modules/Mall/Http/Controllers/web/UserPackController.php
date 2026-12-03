<?php

namespace Modules\Mall\Http\Controllers\web;

use App\Http\Controllers\Controller;
use Modules\Mall\Models\Pack;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

/**
 * The panel's two pack writes of a user's profile (POST /admin/delete-pack/{id}, POST /admin/pack/free), moved from UserController by U4
 * with their behaviour unchanged: the users screen's own grant ('edit-users') or the platform administrator to take a pack away, the
 * platform administrator alone to add or take days.
 */
class UserPackController extends Controller
{
    public function deletePack($id)
    {
        if (! Admin::user()->can('edit-users') && ! Admin::user()->can('*')) {
            abort(403);
        }

        $pack = Pack::find($id);

        if (! $pack) {
            return response()->json([
                'status' => 404,
                'message' => __('not_found'),
            ], 404);
        }

        $pack->delete();

        return Redirect::back();
    }

    public function free(Request $request)
    {
        // free pack days are value given away: platform administrators only (owner via Salim, 10-11)
        if (! Admin::user()->can('*')) {
            abort(403);
        }

        $request->validate([
            'id' => 'required|exists:packs,id',
            'type' => 'required|in:0,1',
            'days' => 'required|integer|min:1',

        ]);

        $pack = Pack::find($request->id);

        // #420: one rule for every duration edit (\Modules\Mall\Support\PackDuration::adjust) - the
        // old code could subtract a pack down to expire = 0, which is the
        // permanent marker, and ignored the raise/lower choice on a pack that
        // had not started.
        try {
            \Modules\Mall\Support\PackDuration::adjust($pack, (int) $request->days, $request->type == 0);
        } catch (\App\Exceptions\InvalidDurationException $e) {
            return Redirect::back()->withErrors(['days' => __('mall::dashboard.packDurationRefused')]);
        }

        return Redirect::back();
    }
}
