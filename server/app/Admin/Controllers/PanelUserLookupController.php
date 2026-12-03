<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\Support\PanelUserLookup;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET admin/panel-user-lookup?uid=… : who a typed UID is, for <x-panel.user-picker>. A signed-in panel account only (the admin route group), throttled,
 * and the answer is the least the card needs: id, name, uid, avatar. Nothing is stored here; the form's own save re-checks the UID (rule PanelUser).
 */
final class PanelUserLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $typed = $request->query('uid');
        $user = is_string($typed) ? PanelUserLookup::find($typed) : null;

        return response()->json(['user' => $user ? PanelUserLookup::card($user) : null])->header('Cache-Control', 'no-store, private');
    }
}
