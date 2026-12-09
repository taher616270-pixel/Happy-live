<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support\Roles;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A user's roles, each read where it is true (owner 11-14: a host, a host agency's owner, a charge agency's owner and a BD are separate
 * roles, and one user may hold several):
 *  - host: in an agency now (users.agency_id > 0);
 *  - host agency owner: the app owner of a live agencies row of type 1 (and a host in it: he may not leave it while he owns it, HostAgencyRules);
 *  - charge agency owner: the app owner of a live agencies row of type 2;
 *  - BD: users.is_bd (the BD feature keeps it in step with its admin_users row).
 *
 * users.type_user holds ONE number: it is no role any more, only a label computed from these for the published apps (legacyTypeUser), and
 * it is written by sync() alone (a ratchet test counts every other writer). Its stored 5 ("admin", no server code reads it) is kept as it
 * is and is no role.
 */
final class UserRoles
{
    public const HOST = 'host';
    public const HOST_AGENCY_OWNER = 'host_agency_owner';
    public const CHARGE_AGENCY_OWNER = 'charge_agency_owner';
    public const BD = 'bd';

    /** the stored label that is kept as it is: no role gives it and none is read from it */
    private const KEPT_LABEL = 5;

    private function __construct(
        public readonly int $userId,
        /** the agency he is a host in now (0: none) */
        public readonly int $agencyId,
        /** the live host agency he owns (0: none) */
        public readonly int $hostAgencyId,
        public readonly bool $chargeAgencyOwner,
        public readonly bool $bd,
        private readonly ?int $storedTypeUser,
    ) {
    }

    /** one user, read as he is now (an unknown id has no role) */
    public static function of(int $userId): self
    {
        return self::forIds([$userId])[$userId] ?? new self($userId, 0, 0, false, false, null);
    }

    /**
     * Many users in two statements whatever their number (a page of a list reads its visible ids once). Unknown ids are left out.
     *
     * Locked (inside a transaction): each user's row is read under FOR UPDATE, in id order, then the agencies he owns under a shared lock,
     * one id at a time. A locking read sees what is committed now, not the transaction's first snapshot, and the user's row is held until
     * the end, so a join, a leave or an ownership written by another connection meanwhile is waited for and seen (Adam 11-14: the rules and
     * the label are read that way). One primary key at a time, never one `IN` statement: on a small table that locks every row (11-14).
     *
     * @param  iterable<int|string>  $userIds
     * @return array<int, self> keyed by user id
     */
    public static function forIds(iterable $userIds, bool $locked = false): array
    {
        $ids = [];
        foreach ($userIds as $id) {
            if ((int) $id > 0) {
                $ids[(int) $id] = true;
            }
        }
        if ($ids === []) {
            return [];
        }
        $ids = array_keys($ids);
        sort($ids);
        $locked = $locked && DB::transactionLevel() > 0;

        $columns = ['id', 'agency_id', 'is_bd', 'type_user'];
        $users = [];
        if ($locked) {
            foreach ($ids as $id) {
                $row = DB::table('users')->where('id', $id)->lockForUpdate()->first($columns);
                if ($row !== null) {
                    $users[] = $row;
                }
            }
        } else {
            $users = DB::table('users')->whereIn('id', $ids)->get($columns)->all();
        }

        $agencies = [];
        if ($locked) {
            foreach ($ids as $id) {
                array_push($agencies, ...DB::table('agencies')->where('app_owner_id', $id)->whereIn('type', [1, 2])->whereNull('deleted_at')->orderBy('id')->sharedLock()->get(['id', 'app_owner_id', 'type'])->all());
            }
        } else {
            $agencies = DB::table('agencies')->whereIn('app_owner_id', $ids)->whereIn('type', [1, 2])->whereNull('deleted_at')->orderBy('id')->get(['id', 'app_owner_id', 'type'])->all();
        }
        $owned = [];
        foreach ($agencies as $agency) {
            $owner = (int) $agency->app_owner_id;
            if ((int) $agency->type === 1) {
                $owned[$owner]['host'] ??= (int) $agency->id;
            } else {
                $owned[$owner]['charge'] = true;
            }
        }

        $roles = [];
        foreach ($users as $row) {
            $id = (int) $row->id;
            $roles[$id] = new self(
                $id,
                max(0, (int) $row->agency_id),
                $owned[$id]['host'] ?? 0,
                $owned[$id]['charge'] ?? false,
                (bool) $row->is_bd,
                $row->type_user === null ? null : (int) $row->type_user,
            );
        }

        return $roles;
    }

    /**
     * The same answer from a user model, reading its relations (ownAgency, shippingAgency): a list that preloads them (the `user_types` and
     * `roles` keys of UserPayload) costs no statement per user.
     */
    public static function ofModel(User $user): self
    {
        $own = $user->ownAgency;
        $charge = $user->shippingAgency;

        return new self(
            (int) $user->getKey(),
            max(0, (int) $user->agency_id),
            $own !== null && $own->deleted_at === null ? (int) $own->getKey() : 0,
            $charge !== null && $charge->deleted_at === null,
            (bool) $user->is_bd,
            $user->type_user === null ? null : (int) $user->type_user,
        );
    }

    public function host(): bool
    {
        return $this->agencyId > 0;
    }

    public function hostAgencyOwner(): bool
    {
        return $this->hostAgencyId > 0;
    }

    /** @return list<string> the roles he holds, in this order (the `roles` key of the user answers) */
    public function names(): array
    {
        return array_keys(array_filter([
            self::HOST => $this->host(),
            self::HOST_AGENCY_OWNER => $this->hostAgencyOwner(),
            self::CHARGE_AGENCY_OWNER => $this->chargeAgencyOwner,
            self::BD => $this->bd,
        ]));
    }

    /**
     * The single number the published apps read as users.type_user: 4 owns a host agency and a charge agency, 2 a host agency, 1 a host,
     * 3 a charge agency and no host, 0 none. A stored 5 stays 5. A host comes before a charge agency: the readers still on the number (a
     * room's salary, the BD's hosts, the unit target: `= 1` / `!= 3`) keep a host who owns a charge agency a host until they read the roles.
     */
    public function legacyTypeUser(): int
    {
        if ($this->storedTypeUser === self::KEPT_LABEL) {
            return self::KEPT_LABEL;
        }

        return match (true) {
            $this->hostAgencyOwner() && $this->chargeAgencyOwner => 4,
            $this->hostAgencyOwner() => 2,
            $this->host() => 1,
            $this->chargeAgencyOwner => 3,
            default => 0,
        };
    }

    /**
     * The published apps' `user_types`: 1 a host, 2 a host agency's owner, 3 a charge agency's owner, 4 a BD ([0]: none). Each from its own
     * role: a stored type_user 3 or 5 is no host (the old ladder read type_user >= 1 / >= 2 and made both a host and a host agent).
     *
     * @return list<int>
     */
    public function legacyUserTypes(): array
    {
        $types = array_keys(array_filter([1 => $this->host(), 2 => $this->hostAgencyOwner(), 3 => $this->chargeAgencyOwner, 4 => $this->bd]));

        return $types === [] ? [0] : $types;
    }

    /**
     * Writes the label (users.type_user) and is_host of these users from their roles: the one writer of type_user. Called after anything
     * that changes a role (a join, a leave, a kick, an agency saved or deleted). Only rows that differ are written; inside a transaction the
     * rows are read under their lock (forIds locked), so a join committing meanwhile is not overwritten with an older is_host.
     *
     * @param  iterable<int|string>  $userIds
     */
    public static function sync(iterable $userIds): void
    {
        foreach (self::forIds($userIds, true) as $roles) {
            $label = $roles->legacyTypeUser();
            $isHost = $roles->host() ? 1 : 0;
            DB::table('users')->where('id', $roles->userId)
                ->where(fn ($q) => $q->whereNull('type_user')->orWhere('type_user', '!=', $label)->orWhereNull('is_host')->orWhere('is_host', '!=', $isHost))
                ->update(['type_user' => $label, 'is_host' => $isHost]);
        }
    }

    /** sync() for one model, which then holds what was written (nothing is left dirty for a later save to write back) */
    public static function syncModel(User $user): void
    {
        if ($user->getKey() === null) {
            return;
        }
        self::sync([(int) $user->getKey()]);
        $row = DB::table('users')->where('id', $user->getKey())->first(['type_user', 'is_host']);
        if ($row !== null) {
            $user->forceFill(['type_user' => $row->type_user, 'is_host' => $row->is_host])->syncOriginalAttributes(['type_user', 'is_host']);
        }
    }
}
