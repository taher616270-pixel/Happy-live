<?php

namespace Modules\SwitchAccount\Services;

use App\Models\User;
use App\Support\Accounts\AccountLinks;
use Illuminate\Support\Facades\Auth;
use Modules\SwitchAccount\Entities\UserAccount;

/** the account links, kept in user_accounts; only POST /api/add-account writes them (#149) */
class EloquentAccountLinks implements AccountLinks
{
    public function refuseCurrentAccount(int $userId, array $fields): void
    {
        if (empty($fields['is_multi'])) {
            return;
        }
        $current = Auth::guard('sanctum')->user();
        if ($current !== null && (int) $current->id === $userId) {
            throw new \Exception(__('Not Allow to add same account'));
        }
    }

    public function linksOnDevices(array $deviceTokens): array
    {
        if ($deviceTokens === []) {
            return ['links' => [], 'users' => []];
        }
        $links = UserAccount::whereIn('device_token', $deviceTokens)->get()->groupBy('device_token')->all();
        $ids = collect($links)->flatten(1)
            ->flatMap(fn ($a) => [$a->parent_user_id, $a->child_user_id])
            ->unique()->values()->all();
        $users = $ids === [] ? [] : User::query()->whereIn('id', $ids)->select(array_merge(['id', 'name', 'uid'], \App\Admin\Support\UserPeerCells::columns()))->get()->keyBy('id')->all();

        return ['links' => $links, 'users' => $users];
    }
}
