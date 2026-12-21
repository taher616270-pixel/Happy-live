<?php

namespace Modules\GamesUtd\Http\Controllers\Web;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\StudioFlow;
use Modules\GamesUtd\Services\Studio\HeldWins;
use Illuminate\Support\Facades\Log;
use Modules\GamesUtd\Support\Studios\StudioRegistry;
use Modules\GamesUtd\Support\Wave\WaveSettings;

/**
 * Games > Held studio wins: the wins a studio's wallet kept back, each with two actions: pay it (release) or leave it
 * unpaid (decline, with an optional note). The permission is `edit-games`. HeldWins does the settling.
 */
class StudioHeldController extends MainController
{
    public $permission_name = 'games';

    public const PER_PAGE = 30;

    public function index(Content $content)
    {
        $this->allow();

        $flows = DB::table('f_games_utd__wave_flows as f')
            ->leftJoin('users as u', 'u.id', '=', 'f.user_id')
            ->where('f.status', StudioFlow::HELD)
            ->orderByDesc('f.id')
            ->select('f.id', 'f.studio', 'f.user_id', 'f.amount', 'f.credited', 'f.held', 'f.reason', 'f.ip', 'f.created_at', 'u.name as user_name')
            ->paginate(self::PER_PAGE);

        return $content
            ->title(__('Held studio wins'))
            ->description(__('Wins a games studio kept back for you to pay or leave unpaid'))
            ->view('games_utd::admin.studio_held', ['flows' => $flows, 'studioTitles' => $this->titles($flows), 'fullHold' => WaveSettings::fullHold(), 'liftedBy' => $this->adminName(WaveSettings::fullHold()['lifted_by'])]);
    }

    public function release(Request $request, HeldWins $held)
    {
        $this->allow();
        $id = (int) $request->validate(['id' => 'required|integer|min:1'])['id'];

        return $this->done($held->release($id, (int) Admin::user()->id));
    }

    public function decline(Request $request, HeldWins $held)
    {
        $this->allow();
        $data = $request->validate(['id' => 'required|integer|min:1', 'note' => 'nullable|string|max:190']);

        return $this->done($held->decline((int) $data['id'], (int) Admin::user()->id, $data['note'] ?? null));
    }

    /**
     * Ends the studio's full hold; nothing else does. Who pressed it and when is saved with the studio's settings and
     * logged.
     */
    public function lift()
    {
        $this->allow();
        $admin = (int) Admin::user()->id;
        $changed = WaveSettings::liftFullHold($admin);
        if ($changed) {
            Log::info('studio full hold lifted', ['admin_id' => $admin]);
        }
        admin_toastr(__('games_utd::studio.' . ($changed ? 'hold_lifted' : 'hold_not_on')), $changed ? 'success' : 'error');

        return redirect(admin_url('game-studio-held'));
    }

    private function adminName(?int $id): ?string
    {
        return $id === null ? null : (DB::table('admin_users')->where('id', $id)->value('name') ?: ('#' . $id));
    }

    private function allow(): void
    {
        if (! Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }
    }

    private function done(string $result)
    {
        $ok = in_array($result, [HeldWins::RELEASED, HeldWins::DECLINED], true);
        admin_toastr(__('games_utd::studio.held_' . $result), $ok ? 'success' : 'error');

        return redirect(admin_url('game-studio-held'));
    }

    /** @return array<int,string> studio number => «Games studio N» for the studios on the page */
    private function titles($flows): array
    {
        $titles = [];
        foreach (StudioRegistry::numbered() as $studio) {
            $titles[(int) $studio->number()] = StudioRegistry::title($studio->code());
        }

        return $titles;
    }
}
