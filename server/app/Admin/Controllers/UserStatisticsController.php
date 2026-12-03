<?php

namespace App\Admin\Controllers;

use App\Models\User;
use App\Helpers\UserCommon;
use Encore\Admin\Layout\Content;
use App\Http\Controllers\Controller;
use Encore\Admin\Auth\Permission;

class UserStatisticsController extends Controller
{
    public function index(Content $content)
    {
        // This screen renders one user's statistics, a card per figure the installed features bring. It extends
        // the framework Controller, not MainController, so neither the inline
        // Permission::check in MainController::index nor EnforceResourcePermission
        // (store/update/destroy only) ever ran for it -- any authenticated
        // staffer holding any one unrelated permission could read it for any
        // uid. Gated on the same slug the sidebar row is bound to
        // (AdminMenuRebuildSeeder: 'user-statistics' => 'browse-users').
        Permission::check('browse-users');

        $query = trim(is_string(request('q')) ? request('q') : '');
        $user = null;
        $matches = collect();

        if (request()->filled('user') && is_string(request('user'))) {
            $user = User::where(\App\Support\Identity\UserNumber::column(), request('user'))
                ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar', 'user_card'))
                ->first();
        } elseif ($query !== '') {
            $matches = User::query()->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar', 'user_card'))
                ->where(fn ($w) => \App\Admin\Support\UserSearch::match($w, $query))
                ->limit(15)
                ->get();

            if ($matches->count() === 1) {
                $user = $matches->first();
                $matches = collect();
            }
        }

        $stats = $user ? $this->buildStats($user) : null;

        return $content
            ->title(trans('User Statistics'))
            ->body(view('admin.user_statistics', [
                'query'   => $query,
                'user'    => $user,
                'matches' => $matches,
                'stats'   => $stats,
            ]));
    }

    private function buildStats(User $user): array
    {
        $data = (new UserCommon())->userMoreStatistics($user);

        // the installed features bring every card, in their own order (each feature's own figures)
        $cards = [];
        foreach (\App\Admin\Support\UserStatisticParts::cards($user) as $card) {
            $cards[] = $card;
        }
        usort($cards, fn (array $a, array $b) => $a['order'] <=> $b['order']);
        $cards = array_map(fn (array $c) => array_diff_key($c, ['order' => 1]), $cards);

        return [
            'cards' => $cards,
            'sections' => \App\Admin\Support\UserStatisticParts::sections($data),
        ];
    }
}
