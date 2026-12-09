<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support\Agencies;

use App\Models\User;

/**
 * PORT AgencyMembership (W6 U2): what happens to a user when he joins, changes or leaves an agency, asked by the base's
 * UserHandling (and through it by ~35 callers: panel actions, the app's kick/accept flows) without naming the agencies feature.
 *
 * The agencies feature binds the real one (it closes the month's target row, finishes the open gift rows, deletes the host job,
 * stamps the "joined agency" history row, clears the agency cache, takes the "host" milestone back). A base without agencies
 * binds {@see NullAgencyMembership}: the user's own agency columns still move, nothing else exists to close.
 *
 * The user is passed by reference and saved here, as UserHandling always did: the caller keeps using the same model.
 */
interface AgencyMembership
{
    /**
     * Moves the user to `$newAgencyId` (null/0 = no agency). Saves. The real one does not write `$newUserType`: users.type_user is a label
     * of the user's roles (UserRoles::sync), and the owner of a live host agency is refused any move out of it (HostAgencyRules).
     */
    public function changeUserAgency(User &$user, ?int $newAgencyId, ?int $newUserType = null): void;

    /** Takes the user out of his agency (or of `$agencyId` when the caller already knows it). `$isApp` = 1 when an agency owner did it from the app. */
    public function kickUserFromAgency(User &$user, int|bool $isApp = 0, int|string|null $agencyId = null): void;

    /** Takes every member out of the agency, in one transaction, and forgets the agency's target rows. */
    public function kickOfAllUsersFromAgency(object $agency): void;

    /** The user owns an agency (panel owner or app owner). */
    public function isOwnerOfAgency(User $user): bool;
}
