<?php

namespace Modules\Levels\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Admin\Rules\PanelUser;
use App\Admin\Support\AccountPickers;
use App\Admin\Support\PanelUserLookup;
use App\Contracts\AdminRecordScope;
use App\Models\User;
use App\Support\Identity\UserNumber;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Levels\Services\ExpGrants;

/**
 * «Grant level points»: the one place a panel user gives a user experience by hand. Always points (through ExpAwarder); the page may ask in
 * levels and works the points out. Its own permission, a reason, one grant per form token, and a log under the form.
 */
class LevelGrantController extends MainController
{
    public const PERMISSION = 'levels.add-exp';

    public function __construct(private readonly ExpGrants $grants) {}

    private function allow(): void
    {
        if (! Admin::user()->can(self::PERMISSION) && ! Admin::user()->can('*')) {
            abort(403);
        }
    }

    public function page(Request $request, Content $content)
    {
        $this->allow();

        $history = $this->ownUsersOnly(DB::table('f_levels__exp_grants as g')
            ->leftJoin('admin_users as a', 'a.id', '=', 'g.admin_id')
            ->leftJoin('users as u', 'u.id', '=', 'g.user_id'))
            ->orderByDesc('g.id')->limit(100)
            ->get(['g.*', 'a.name as admin_name', 'u.name as user_name', DB::raw(UserNumber::column('u') . ' as user_uid')]);

        // the user asked for in the address is shown only when this account may see him (the picker draws his name)
        $asked = User::query()->find((int) $request->query('user'));
        $userId = $asked !== null && PanelUserLookup::find(UserNumber::of($asked))?->getKey() === $asked->getKey() ? (int) $asked->getKey() : 0;

        return $content
            ->title(trans('Grant level points'))
            ->body(view('levels::admin.grant', [
                'history' => $history,
                'userId' => $userId,
                'maxPoints' => ExpGrants::MAX_POINTS,
            ]));
    }

    /** The other box of the pair, worked out: points -> the level it gives, or a level -> the points it needs. */
    public function preview(Request $request): JsonResponse
    {
        $this->allow();

        $data = $request->validate([
            'user_id' => ['required', new PanelUser()],
            'ladder' => ['required', 'in:wealth,charm'],
            'from' => ['required', 'in:points,level'],
            'value' => ['required', 'integer', 'min:0', 'max:' . ExpGrants::MAX_POINTS],
        ]);
        $user = User::query()->find((int) $data['user_id']);
        if ($user === null) {
            return response()->json(['ok' => false, 'message' => __('No user has this id.')], 422);
        }

        $result = $data['from'] === 'points'
            ? $this->grants->levelAfterPoints($user, $data['ladder'], (int) $data['value']) + ['status' => 'ok']
            : $this->grants->pointsForLevel($user, $data['ladder'], (int) $data['value']);

        return response()->json($result + ['ok' => true, 'name' => (string) $user->name]);
    }

    /** A log (or any list of users) of an account bound to areas shows its own areas' users only; the same rule as the user picker (PanelUserLookup). */
    private function ownUsersOnly(Builder $query): Builder
    {
        $areas = AccountPickers::tenantAreaIds();
        if ($areas === []) {
            return $query;
        }
        $column = app(AdminRecordScope::class)->territoryColumn();

        return $column === null ? $query->whereRaw('1 = 0') : $query->whereIn('u.' . $column, $areas);
    }

    public function grant(Request $request)
    {
        $this->allow();

        $data = $request->validate([
            'user_id' => ['required', new PanelUser()],
            'ladder' => ['required', 'in:wealth,charm'],
            'amount' => ['required', 'integer', 'min:1', 'max:' . ExpGrants::MAX_POINTS],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'grant_token' => ['required', 'uuid'],
        ]);

        $result = $this->grants->grant((int) Auth::id(), (int) $data['user_id'], $data['ladder'], (int) $data['amount'], trim($data['reason']), $data['grant_token']);
        Log::info('level exp granted by an admin', ['admin_id' => (int) Auth::id(), 'user_id' => (int) $data['user_id'], 'ladder' => $data['ladder'], 'amount' => (int) $data['amount'], 'given' => $result['given']]);

        if ($result['given'] > 0) {
            admin_toastr(__(':amount XP added — the level is now :level', ['amount' => number_format($result['given']), 'level' => $result['level_after']]), 'success');
        } else {
            admin_toastr(__('Nothing was granted: this form was already submitted.'), 'warning');
        }

        return redirect(url(config('admin.route.prefix') . '/level-grants?user=' . (int) $data['user_id']));
    }
}
