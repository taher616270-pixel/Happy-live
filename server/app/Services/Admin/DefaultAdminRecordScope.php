<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Contracts\AdminRecordScope;
use App\Http\Middleware\AuthenticateWeb;
use App\Support\StrictId;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\DB;

/**
 * The base's answer to AdminRecordScope when no feature with areas is installed: there is no territory to carve, so an
 * unrestricted (platform) account reaches everything and ANY other account reaches nothing. Never an empty list for the latter:
 * [] reads as "no restriction" in every caller (see the contract).
 */
final class DefaultAdminRecordScope implements AdminRecordScope
{
    public function scopedIds(): array
    {
        $admin = Admin::user();

        if ($admin && ! $this->isUnrestrictedAccountType($admin->type)) {
            return [0];
        }

        return [];
    }

    public function scopedIdsFor($adminId): array
    {
        // a signed-in account that cannot preview is judged by itself, whatever id it passes
        $actor = Admin::user();
        $subject = ($actor && ! $this->canPreviewScope()) ? $actor->id : $adminId;

        // nobody named (null / 0 / '0' / ''): an explicit-id question about "nobody" must never read as "everybody"
        if (blank($subject) || (int) $subject === 0) {
            return [0];
        }

        $account = DB::table('admin_users')->where('id', $subject)->whereNull('deleted_at')->first(['type']);

        return ($account !== null && $this->isUnrestrictedAccountType($account->type)) ? [] : [0];
    }

    public function constrainUsers($query, ?string $through = null)
    {
        return $this->constrainRows($query, $this->filteredScopedIds());
    }

    /** No areas without the feature: a restricted scope ([0]) is a false constraint, and there is no column to name. */
    public function constrainRows($query, array $scope)
    {
        return $scope === [] ? $query : $query->whereRaw('1 = 0');
    }

    public function ownAreaIds(object $admin): array
    {
        return [];
    }

    public function areaBoundKinds(): array
    {
        return [];
    }

    public function areaManagerKinds(): array
    {
        return [];
    }

    public function territoryColumn(): ?string
    {
        return null;
    }

    public function territoryExists(int $id): bool
    {
        return false;
    }

    /** No areas to pick from without the feature: the filter has nothing to narrow, so it is the scope itself. */
    /** No areas to pick from without the feature: the filter has nothing to narrow, so it is the scope itself. */
    public function filteredScopedIds(): array
    {
        return $this->scopedIds();
    }

    public function isIdInScope($areaId): bool
    {
        // Never `(int) $areaId`; only a plain positive integer, or the "no area" value some rows carry, is judged
        $id = StrictId::isNone($areaId) ? 0 : StrictId::parse($areaId);

        if ($id === null) {
            return false;
        }

        $scope = $this->scopedIds();

        // [0] is "reaches nobody", not "the area with id 0": a restricted account is in no scope at all
        return $scope === [] || ($scope !== [0] && in_array($id, $scope, true));
    }

    public function canPreviewScope(): bool
    {
        $admin = Admin::user();

        return $admin !== null
            && $this->isUnrestrictedAccountType($admin->type)
            && ($admin->isAdministrator() || $admin->can('*'));
    }

    public function isUnrestrictedAccountType(?string $type): bool
    {
        return AuthenticateWeb::panelOwnsType('admin', $type);
    }

    public function resolveScopeAccountId(): ?int
    {
        return null;
    }

    /** No territories without the feature: every account is outside them, and "outside" is closed ([0]), never an empty list. */
    public function lookupAccount(int $adminId): array
    {
        return $this->accountScope($adminId);
    }

    public function accountScope(?int $adminId = null): array
    {
        return [
            'kind' => 'none',
            'account_id' => null,
            'area_ids' => [0],
            'team_admin_ids' => [],
            'territory_admin_ids' => [],
        ];
    }
}
