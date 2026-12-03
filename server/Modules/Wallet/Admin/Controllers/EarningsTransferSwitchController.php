<?php

namespace Modules\Wallet\Admin\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The user profile's "earnings transfer" switch (POST admin/users/{id}/toggle-earnings-transfer, gate charge-switch-users): it was a
 * method of the base users screen until 2026-10-23. Same uri, name and gate. It stays with the dollar wallet on purpose: a build
 * with this feature and without payment_gateways still lets the platform admin stop one user's transfers. The column is
 * users.earnings_transfer_enabled: 1 = transfers are blocked; this feature makes sure it exists (migration 2026_11_04_120000,
 * declared in its users-columns.json), so the switch never meets a missing column.
 *
 * The page may send the value it wants (`blocked` = 0 or 1), which is written as it is; without it the switch turns the stored value over
 * in one UPDATE. Either way the answer is the state after the save, and two admins can not lose each other's write.
 */
class EarningsTransferSwitchController extends Controller
{
    public function __invoke(Request $request, $id)
    {
        if (! Admin::user()->can('charge-switch-users') && ! Admin::user()->can('*')) {
            abort(403);
        }

        $user = User::findOrFail($id);
        $asked = $request->input('blocked');
        if ($asked !== null && (! is_scalar($asked) || ! in_array((string) $asked, ['0', '1'], true))) {
            return response()->json(['status' => false, 'message' => __('Invalid request data.')], 422);
        }

        $blocked = $asked === null ? self::toggle((int) $user->getKey()) : self::set((int) $user->getKey(), (string) $asked === '1');

        return response()->json(['status' => true, 'message' => $blocked ? __('Disabled Transfer Earnings!') : __('Enabled Transfer Earnings!')]);
    }

    /** @return bool the stored value after the write: true = blocked */
    public static function set(int $userId, bool $blocked): bool
    {
        DB::table('users')->where('id', $userId)->update(['earnings_transfer_enabled' => $blocked ? 1 : 0]);

        return self::stored($userId);
    }

    /** @return bool the stored value after the write: true = blocked */
    public static function toggle(int $userId): bool
    {
        DB::table('users')->where('id', $userId)->update(['earnings_transfer_enabled' => DB::raw('IF(earnings_transfer_enabled = 1, 0, 1)')]);

        return self::stored($userId);
    }

    private static function stored(int $userId): bool
    {
        return (int) DB::table('users')->where('id', $userId)->value('earnings_transfer_enabled') === 1;
    }
}
