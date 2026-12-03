<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AdminWebPushToken;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The panel account stores the browser's push token (the bell on Firebase Web Push). Open to every signed-in panel actor on
 * purpose (it only ever writes the caller's own row), so what it accepts is the token's shape: an FCM registration
 * token is ASCII letters, digits and `:_-`, a few hundred characters at most.
 */
final class SaveAdminFcmTokenController extends Controller
{
    public const MAX_LENGTH = 512;

    public function __invoke(Request $request): JsonResponse
    {
        $admin = Admin::user();
        if ($admin === null) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $data = $request->validate(self::rules());

        $row = AdminWebPushToken::remember((int) $admin->id, $data['token']);

        return response()->json(['status' => 'success'])
            ->cookie(AdminWebPushToken::BROWSER_COOKIE, $row->token_hash, 60 * 24 * 365, '/', null, null, true, false, 'lax');
    }

    /** /D: `$` alone would also match before a trailing newline */
    public static function rules(): array
    {
        return ['token' => ['required', 'string', 'max:' . self::MAX_LENGTH, 'regex:/^[A-Za-z0-9:_\-]+$/D']];
    }
}
