<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * P4 (ports backlog): which areas (the territory an account works in) the signed-in panel account may reach. The BASE asks this contract
 * and never names an area itself; the feature that has areas binds its own implementation. With no such feature installed the base
 * binds App\Services\Admin\DefaultAdminRecordScope: no territory to carve, so a platform account reaches everything.
 *
 * The base restricts a list through constrainUsers() / constrainRows() (the column is the implementation's); it never writes the column.
 *
 * THE RULE EVERY IMPLEMENTATION KEEPS (a security rule, reviewed by security): the id lists mean
 *   []   "no restriction", answered ONLY for an account type that is genuinely unrestricted (isUnrestrictedAccountType() is true), or
 *        when nobody is signed in (a queued job);
 *   [0]  "reaches no row", the answer for every other admin: a restricted account with no territory, an unknown / deleted / blank id,
 *        an out-of-scope filter. Returning [] there fails OPEN.
 */
interface AdminRecordScope
{
    /**
     * Narrow a USERS query to the rows the signed-in admin may reach, cut by the filter the admin picked (filteredScopedIds()).
     * The one way the base restricts a panel list by the area an account works in: the base never names the column. $through is the
     * relation (on the model $query is over) whose users are judged ('user' for a ban); null = $query is over users.
     * Unrestricted: $query untouched. Anything else that reaches nobody: a false constraint, never a missing one.
     * Returns the same $query.
     */
    public function constrainUsers($query, ?string $through = null);

    /**
     * Narrow a query over rows that carry the area to the ids a
     * SENDER scope list names (the shape of scopedIds()): [] = no narrowing, [0] = nobody. Fail-closed like constrainUsers().
     */
    public function constrainRows($query, array $scope);

    /**
     * The areas the panel account row $admin belongs to by itself, as plain ids: [] = none. The fallback the user pickers confine an
     * account to when no panel scope applies to it (an account that is not a platform one and owns no territory).
     *
     * @return list<int>
     */
    public function ownAreaIds(object $admin): array;

    /**
     * The panel kinds (AuthenticateWeb::registerPortal 'kind') whose user pickers are cut to the areas of the account itself; every other
     * kind keeps the picker it had. [] when the server has no areas.
     *
     * @return list<string>
     */
    public function areaBoundKinds(): array;

    /**
     * The kinds of the accounts that manage other accounts' areas (a manager of several areas and its sub accounts): a picker that
     * names such an account reads the areas it spans through lookupAccount(). [] when the server has none.
     *
     * @return list<string>
     */
    public function areaManagerKinds(): array;

    /** The column the area lives in on rows that carry one, or null when the server has no areas (nothing to carve by). */
    public function territoryColumn(): ?string;

    /** Whether the plain positive $id names an area that exists (the checks that pin a screen to one area). */
    public function territoryExists(int $id): bool;

    /** Area ids in scope for the signed-in admin; [] = unrestricted, [0] = nothing. */
    public function scopedIds(): array;

    /** Area ids in scope for $adminId (the signed-in scoped account is judged by itself, whatever id it passes). */
    public function scopedIdsFor($adminId): array;

    /** A client-supplied area filter, only ever an INTERSECTION with the real scope: [] all, [0] nothing. */
    public function filteredScopedIds(): array;

    /** Whether the raw $areaId may be written to the session for this admin (plain positive int, or "no area"). */
    public function isIdInScope($areaId): bool;

    /** Whether the signed-in admin may preview another manager's data (platform administrators only). */
    public function canPreviewScope(): bool;

    /** The one definition of "an account type with no territory limit". */
    public function isUnrestrictedAccountType(?string $type): bool;

    /** The scoped account in scope for this request, if the feature has such a thing; the default has none. */
    public function resolveScopeAccountId(): ?int;

    /**
     * The territory of one panel account as plain data, for the callers that carve rows by team and entity (a feature record list
     * scopes, the user-search pickers) instead of by area filter. $adminId null = the signed-in account; a signed-in scoped account is
     * judged by itself whatever id it passes (the same rule as scopedIdsFor). The same fail-closed rule as the lists above:
     * an unknown, deleted or blank account is kind 'none' with area_ids [0], never [].
     *
     * A consumer tells a platform account from "no territory" by `kind` ('platform' vs 'none'), NEVER by a null id: a platform account
     * also has a null account_id and empty team lists, exactly like 'none'. The territories the implementation knows (the account at the root of
     * its team, its own entities ...) are extra keys of its own; a consumer reads them with a default (`?? null`), and a platform
     * without such an implementation has none.
     *
     * The territory rules belong to the implementation: it knows which areas an account manages, which root accounts those areas hold
     * WHATEVER their parent_id, and their sub accounts (the sub-account type accounts whose parent is one of them). A sub account's root must exist,
     * be undeleted and be of the matching type, otherwise the account is 'none'.
     *
     * HOW IT DIFFERS FROM THE LISTS ABOVE (scopedIds / scopedIdsFor), read by whoever migrates a caller:
     *  - a manager holding several areas: area_ids is the union of their areas (scopedIds read the same union); only
     *    the entity id is the first row.
     *  - a sub-account type account: area_ids is its PARENT account's area (scopedIds used the sub account's own
     *    area column) - the sub account works on the area's records, so the territory is the parent's; this is WIDER when the two differ.
     *  - a feature-portal account, and anything that is not a scoped kind, its sub-account kind or platform: kind 'none', [0]
     * .
     *  - a sub-account type whose root account is soft-deleted, missing or of another type: kind 'none', [0] (the lists above still read the
     *    parent's areas through the sub account's parent_id).
     *  - a scoped / sub-account type with no area (area column null or 0, on it or on its parent): area_ids [0], never [].
     *
     * @return array{
     *     kind: 'platform'|'none'|the kind a registered panel names (AuthenticateWeb::registerPortal 'kind'; the account type for a sub account),
     *     account_id: ?int,
     *     area_ids: list<int>,           [] ONLY for 'platform'; [0] for 'none' and for a restricted account with no area
     *     team_admin_ids: list<int>,        that root account and its sub accounts (the "entity" team)
     *     territory_admin_ids: list<int>    the team plus the accounts under it
     * }
     */
    public function accountScope(?int $adminId = null): array;

    /**
     * The same description as accountScope(), for the account WHOEVER IS ASKED ABOUT, not pinned to the signed-in one.
     *
     * FOR THE PICKERS (user search, selectables) that take an account id from the request and filter what the signed-in admin may
     * see by themselves (`$areaIds`, the scope lists above). IT IS NEVER A SCOPE FILTER FOR THE SIGNED-IN ACCOUNT: asking
     * about someone else's id says nothing about what the caller may reach. Only UserSearchRepository calls it (a source ratchet
     * pins that). Same fail-closed rule: an unknown, deleted, zero or negative id is kind 'none', area_ids [0].
     *
     * @return array the shape of accountScope()
     */
    public function lookupAccount(int $adminId): array;
}
