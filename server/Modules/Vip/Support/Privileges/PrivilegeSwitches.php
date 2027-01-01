<?php

declare(strict_types=1);

namespace Modules\Vip\Support\Privileges;

/**
 * PORT PrivilegeSwitches: the user's own ON/OFF choice for a privilege that has a button (the registered kinds that say `user_switch`:
 * PrivilegeKinds::enforced()). One answer per user and type, not per subscription:
 * the hide / un-hide buttons switch every pack of the type at once, and a VIP row is replaced, renewed or over while the user's
 * choice stays.
 *
 * Only the user's OWN choice is recorded here; the VIP's main button flipping its items with the VIP is not a choice. Absence
 * means ON (a new subscription's items are written ON, as they always were). Phase 1 (#1309): recorded next to the pack's is_used,
 * which stays authoritative for every reader. Phase 2 (#1309): PrivilegeGate::has answers false for an enforced type the user switched off.
 *
 * The VIP feature binds the real one; a base without it binds NullPrivilegeSwitches (nothing recorded, always ON).
 */
interface PrivilegeSwitches
{
    /** the user's choice; true when he never chose */
    public function isOn(int $userId, int $type): bool;

    /**
     * The types (PrivilegeKinds::enforced()) a whole list of users switched OFF, in one query: user id => type => true. Users who
     * never chose, or chose ON, are absent. PrivilegeGate asks it (phase 2, #1309).
     *
     * @param  int[]  $userIds
     * @return array<int,array<int,true>>
     */
    public function offTypes(array $userIds): array;

    /** records the choice (idempotent: the same answer twice writes one row) */
    public function set(int $userId, int $type, bool $on): void;
}
