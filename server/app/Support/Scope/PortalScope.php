<?php

namespace App\Support\Scope;

use App\Http\Middleware\AuthenticateWeb;
use App\Contracts\AdminRecordScope;
use App\Support\Ids;
use Encore\Admin\Facades\Admin;

/**
 * "Who may see which areas" - the one entry point (portal scope plan, step 2).
 *
 * THIS IS A WRAPPER. Every answer is the answer the AdminRecordScope port gives, byte for byte
 * (tests/Feature/Portal/ScopeGoldenMatrixTest proves it for every account x session of the golden
 * matrix, quirks included). Nothing moves behind it yet; later steps migrate the call sites onto it
 * so the five ways portals decide scope collapse into this one.
 *
 *   PortalScope::current()            the signed-in account, with the session (filter / preview keys)
 *   PortalScope::forAdmin($idOrRow)   an explicit account, no session (jobs, selectables, exports)
 *   ->areaIds()                    the areas it may touch: [] = unrestricted (a platform account),
 *                                     [0] = a restricted account that owns nothing - never an empty list
 *   ->isUnrestricted()                areaIds() === []
 *   ->filteredAreaIds()            areaIds() narrowed by the area filter the admin picked (current() only)
 *   ->allowsArea($raw)             may this id be written / selected: a whole id (or the "no area"
 *                                     value) inside areaIds(); junk is never allowed
 *   ->canPreviewScope()            may the signed-in account ask about another account's scope (the platform administrator)
 *   ->rootAdminId()                   the account tree root: a scoped panel's primary account is its own root, a
 *                                     sub account's root is its parent (current() only)
 *   ->kind()                          platform | none | the kind a registered panel names (AuthenticateWeb::registerPortal)
 *   ->constrain($query, $column)      the read constraint every portal grid applies (see below)
 *   PortalScope::unrestricted()       the platform itself, said out loud (jobs / exports that really mean "all")
 *
 * forAdmin() FAILS CLOSED: null, 0, '0', '', junk ('5abc', '05', ...), a deleted account and an id that is no
 * account all answer [0] ("reaches nobody"), never []. [] is only ever a platform account - or unrestricted().
 *
 * forAdmin($other) inside a signed-in scoped-portal request answers that account's own scope, not $other's: the
 * account is judged by itself whatever id it passes (the AdminRecordScope port).
 * That is intended - a scoped account cannot read another manager's territory by naming them. A platform account
 * may name another account.
 */
final class PortalScope
{
    private function __construct(
        private readonly bool $signedIn,
        private readonly ?int $adminId,
        private readonly bool $platform = false,
        /** @var list<int>|null a scope pinned to one area (forArea()), independent of any account */
        private readonly ?array $fixedAreas = null,
        /** the kind (as a registered panel names it) a scope pinned to an area answers to; only read with $fixedAreas */
        private readonly ?string $fixedKind = null
    ) {
    }

    /** The whole platform, explicitly: no area limit. Never the answer to a missing id. */
    public static function unrestricted(): self
    {
        return new self(false, null, true);
    }

    /**
     * The signed-in account, session included. With NO logged-in admin (an app user on the API, a console
     * command) the scope is unrestricted: who may reach a route at all is the middleware's job, this class only
     * answers "which areas" for an account that exists.
     */
    public static function current(): self
    {
        return new self(true, null);
    }

    /**
     * A scope pinned to ONE area, whoever is signed in (the screens a platform account opens for an area
     * it names). $id must be a plain positive id (Ids::one) of an area that exists (the AdminRecordScope says so), checked here at construction;
     * anything else - null, 0, junk, an array, an area that is not there - is the reaches-nobody scope [0], never
     * "no limit", so a constraint built from it matches nothing. $kind is the kind of the registered panel the screen belongs to.
     */
    public static function forArea(mixed $id, string $kind): self
    {
        $one = Ids::one($id);
        $exists = $one !== null && app(AdminRecordScope::class)->territoryExists($one);

        return new self(false, null, false, [$exists ? $one : 0], $kind);
    }

    /** An explicit account (an id or any model with a key), no session. */
    public static function forAdmin(mixed $admin): self
    {
        $id = is_object($admin) ? Ids::one($admin->getKey()) : Ids::one($admin);

        return new self(false, $id ?? 0);   // not an id -> 0 -> [0]
    }

    public function areaIds(): array
    {
        if ($this->fixedAreas !== null) {
            return $this->fixedAreas;
        }

        if ($this->platform) {
            return [];
        }

        return $this->signedIn
            ? app(AdminRecordScope::class)->scopedIds()
            : app(AdminRecordScope::class)->scopedIdsFor($this->adminId);
    }

    public function isUnrestricted(): bool
    {
        return $this->areaIds() === [];
    }

    /** areaIds() narrowed by the area filter the admin picked. For an explicit account there is no session: the same list. */
    public function filteredAreaIds(): array
    {
        return $this->signedIn ? app(AdminRecordScope::class)->filteredScopedIds() : $this->areaIds();
    }

    /**
     * The read constraint: rows whose $column is inside this scope. Unrestricted -> the query untouched;
     * anything else -> whereIn($column, areaIds()) - and areaIds() is never [] for a restricted
     * account, so the filter can never silently drop ("fail open"). $filtered narrows by the session's
     * area filter (the platform grids' picker).
     *
     * @template T of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     * @param  T  $query
     * @return T
     */
    public function constrain($query, ?string $column = null, bool $filtered = false)
    {
        $ids = $filtered ? $this->filteredAreaIds() : $this->areaIds();

        if ($ids === []) {
            return $query;
        }

        // no column named and none known (a server with no areas): nothing to cut by, so nothing is reached
        $column ??= app(AdminRecordScope::class)->territoryColumn();
        if ($column === null) {
            $ids = [0];
        }

        // [0] = "reaches nobody". NOT whereIn($column, [0]): a column with no foreign key defaults to 0
        // (users' area column), so that would return every area-0 row. Nothing is nothing.
        return $this->restrict($query, $ids === [0], fn ($q) => $q->whereIn($column, $ids));
    }

    /**
     * The read constraint of a portal that is bounded by WHO OWNS the row, not by an area (a panel registered with
     * `owner_scoped`): its account sees the rows whose $ownerColumn is its own id. Such an account works in any area
     * So the area is not what bounds it. Fails closed: an owner scope with no usable id matches nothing, never "no
     * filter". Every other kind of scope is answered by constrain() exactly as before.
     *
     * @template T of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     * @param  T  $query
     * @return T
     */
    public function constrainOwned($query, string $ownerColumn, ?string $areaColumn = null, bool $filtered = false)
    {
        if (! AuthenticateWeb::isOwnerScopedKind($this->kind())) {
            return $this->constrain($query, $areaColumn, $filtered);
        }

        $owner = $this->ownerAccountId();

        return $this->restrict($query, $owner === null, fn ($q) => $q->where($ownerColumn, $owner));
    }

    /**
     * The id an owner-scoped portal is pinned to: the signed-in account, or the explicit account of forAdmin(). null for every
     * other kind of scope (a tenant, the platform, nobody) - never 0 or junk.
     */
    public function ownerAccountId(): ?int
    {
        if (! AuthenticateWeb::isOwnerScopedKind($this->kind())) {
            return null;
        }

        return $this->signedIn ? Ids::one(Admin::user()?->id) : Ids::one($this->adminId);
    }

    /** The id a write of an owner-scoped portal is stamped with, from the scope and never from the request; 403 for any other scope. */
    public function pinnedOwnerId(): int
    {
        $id = $this->ownerAccountId();

        if ($id === null) {
            abort(403, __('not allowed'));
        }

        return $id;
    }

    /**
     * Narrow $query by $apply, once, whatever else is queued on it. $none = "reaches nobody": the constraint is a false one,
     * never a missing one.
     *
     * laravel-admin grids hand over Encore\Admin\Grid\Model, which only RECORDS the calls and builds the query later: there is
     * no wheres list to inspect. The scope goes in as ONE closure group, so it ANDs with whatever else is queued because an
     * or-where queued before OR after it is refused (LogicException) rather than guessed: the replay is flat, so such an `or`
     * would escape the scope.
     */
    private function restrict($query, bool $none, \Closure $apply)
    {
        if ($query instanceof \Encore\Admin\Grid\Model) {
            $this->guardGridQueue($query);

            return $query->where(fn ($q) => $none ? $q->whereRaw('1 = 0') : $apply($q));
        }

        // A top-level `or` among the caller's wheres (`status = 1 OR name like x`) would let the scope bind only
        // the last branch. The existing wheres are wrapped in ONE nested group first, so the scope ANDs with all
        // of them whatever the caller wrote.
        $base = $query;
        if ($query instanceof \Illuminate\Database\Eloquent\Relations\Relation) {
            $base = $query->getQuery();
        }
        if ($base instanceof \Illuminate\Database\Eloquent\Builder) {
            $base = $base->getQuery();
        }

        $hasOr = false;
        foreach ($base->wheres as $i => $where) {
            if ($i > 0 && strtolower((string) ($where['boolean'] ?? 'and')) === 'or') {
                $hasOr = true;
                break;
            }
        }

        if ($hasOr) {
            $nested = $base->forNestedWhere();
            $nested->wheres = $base->wheres;
            $nested->setBindings($base->getRawBindings()['where'], 'where');
            $base->wheres = [];
            $base->setBindings([], 'where');
            $base->addNestedWhereQuery($nested, 'and');
        }

        return $none ? $query->whereRaw('1 = 0') : $apply($query);
    }
    /**
     * Encore\Admin\Grid\Model keeps its recorded calls in a protected collection. Before the scope goes in, an
     * or-where already queued is refused (the scope would bind only the last branch); after it, the queue is
     * swapped for one that refuses a later or-where. orderBy*, whereHas, filters etc. are not ors and pass.
     */
    private function guardGridQueue(\Encore\Admin\Grid\Model $model): void
    {
        $property = new \ReflectionProperty($model, 'queries');
        $queries = $property->getValue($model);

        foreach ($queries as $queued) {
            if (ScopedGridQueries::isOrWhere($queued)) {
                throw new \LogicException('PortalScope::constrain() must be applied before any orWhere is queued on a grid model.');
            }
        }

        if (! $queries instanceof ScopedGridQueries) {
            $property->setValue($model, new ScopedGridQueries($queries->all()));
        }
    }

    /**
     * The one-record (and batch) gate: 404 unless EVERY id is a record inside this scope. $ids is whatever the
     * route carried ('7', '7,9' from a bulk delete); each one must be a plain positive integer (Ids), so a
     * guard and the vendor never look at different rows ('5,9' truncating to 5, '05', '+5'). 404, not 403:
     * another tenancy's record is not disclosed. $model is a ScopedModels key. Unrestricted passes any id of a
     * well-formed batch; a record that does not exist is a 404 for everybody.
     */
    public function authorize(string $model, mixed $ids): void
    {
        $definition = ScopedModels::get($model);

        Ids::each($ids, function ($one) use ($definition) {
            $query = $definition['model']::query()->where('id', $one);

            if (isset($definition['team'])) {
                // also owned by this account's tree root
                $root = $this->tenantRootId();
                $root === null ? $query->whereRaw('1 = 0') : $query->where($definition['team'], $root);
            }

            if ($definition['via'] === null) {
                $this->constrain($query, $definition['column']);
            } else {
                $query->whereHas($definition['via'], fn ($owner) => $this->constrain($owner, $definition['column']));
            }

            if (! $query->exists()) {
                abort(404, __($definition['notFound']));
            }
        });
    }

    /**
     * The accounts whose rows this scope reaches by WHO CREATED them (not by an area column): the account types and ids of its
     * account tree. A scoped panel sees what its root account and the root's sub-accounts made.
     * Anything else (no account tree) reaches nobody: both lists are empty, and a whereIn([]) matches nothing.
     *
     * @return array{types: list<string>, ids: list<int>}
     */
    public function tenantTeam(): array
    {
        $kind = $this->kind();
        $types = [];      // no tenant tree: whereIn([]) matches nothing
        $accounts = [];
        $portal = AuthenticateWeb::tenantPortalOfKind($kind);

        if ($portal !== null) {
            $types = $portal['types'];
            $root = $this->tenantRootId();
            $accounts = $root === null ? [] : array_merge([$root], $this->childrenOf($root)->pluck('id')->map(fn ($i) => (int) $i)->all());
        }

        return ['types' => $types, 'ids' => $accounts];
    }

    /**
     * The one area a write lands in, from the SCOPE and never from the request: the single real area of
     * an area-bound account, null for anything else (a multi-area tenant spans several, the platform spans all, an
     * account that owns nothing has none).
     */
    public function pinnedAreaId(): ?int
    {
        $ids = array_values(array_filter($this->areaIds(), fn ($id) => (int) $id > 0));

        return count($ids) === 1 && $this->areaIds() === $ids ? (int) $ids[0] : null;
    }

    /**
     * The area a form asks to write into, checked against the scope: 403 for anything that is not a plain
     * positive id inside it. An area-bound account with no value written pins its own area (its form carries
     * a hidden field it could have forged); everywhere else a missing value is a 403 too - an empty scope is
     * always refused, and 0 / null / junk never pass for "no area".
     */
    public function validatedAreaId(mixed $raw): int
    {
        $pinned = $this->pinnedAreaId();

        if ($pinned !== null && Ids::isNone($raw)) {
            return $pinned;
        }

        $id = Ids::one($raw);

        if ($id === null || ! $this->allowsArea($id)) {
            abort(403, __('not allowed'));
        }

        return $id;
    }

    /** The account tree root a write is parented to (a scoped panel's primary account is its own root); 403 when there is none. */
    public function pinnedRoot(): int
    {
        $root = $this->tenantRootId();

        if ($root === null) {
            abort(403, __('not allowed'));
        }

        return $root;
    }

    public function allowsArea(mixed $area): bool
    {
        if ($this->signedIn) {
            return app(AdminRecordScope::class)->isIdInScope($area);
        }
        // (explicit / unrestricted: same rule, judged on this scope's own list)

        $id = Ids::isNone($area) ? 0 : Ids::one($area);

        if ($id === null) {
            return false;
        }

        $scope = $this->areaIds();

        return $scope === [] || in_array($id, $scope, true);
    }

    public function canPreviewScope(): bool
    {
        return $this->signedIn && app(AdminRecordScope::class)->canPreviewScope();
    }

    /** The account tree root of the signed-in account (what scopeRootId() returns in the sub-account screens). */
    public function rootAdminId(): ?int
    {
        $user = $this->signedIn ? Admin::user() : null;

        if (!$user) {
            return null;
        }

        // a sub account's parent_id is a real account id or nothing: 0 / '' / junk is "no parent", never a root
        // (admin_users.parent_id defaults around 0, and whereNull / where(parent_id, 0) are different rows)
        return in_array($user->type, AuthenticateWeb::tenantRootTypes(), true) ? Ids::one($user->id) : Ids::one($user->parent_id);
    }

    /**
     * The sub-accounts of this account's tree root (rootAdminId()): the admin_users rows whose parent_id IS the
     * root, optionally of one type (a scoped panel's sub-account type). No root (platform, an owner-scoped account, nobody signed in) is a
     * query that matches nothing - never `parent_id IS NULL`, which would be every parentless account.
     *
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\Admin>
     */
    public function rootChildren(?string $type = null)
    {
        return $this->childrenOf($this->tenantRootId(), $type);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<\App\Models\Admin> */
    private function childrenOf(?int $root, ?string $type = null)
    {
        $query = \App\Models\Admin::query();

        if ($root === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('parent_id', $root);

        return $type === null ? $query : $query->where('type', $type);
    }

    /**
     * Ids of rootChildren(), plus the root itself when $withRoot. Never [] (which everywhere else means
     * "unrestricted"): no root / no children gives [0], a list that matches no account.
     *
     * @return int[]
     */
    public function rootChildIds(?string $type = null, bool $withRoot = false): array
    {
        $ids = $this->rootChildren($type)->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($withRoot && ($root = $this->tenantRootId()) !== null) {
            $ids[] = $root;
        }

        return $ids === [] ? [0] : array_values(array_unique($ids));
    }

    /** rootAdminId(), but only for an account of a scoped panel (its root or sub-accounts): any other admin that happens to carry a parent_id owns no tree. */
    private function tenantRootId(): ?int
    {
        $type = $this->signedIn ? Admin::user()?->type : null;

        return in_array($type, AuthenticateWeb::tenantTypes(), true) ? $this->rootAdminId() : null;
    }

    public function kind(): string
    {
        if ($this->fixedAreas !== null) {
            return $this->fixedAreas === [0] ? 'none' : ($this->fixedKind ?? 'none');
        }

        if ($this->platform) {
            return 'platform';
        }

        if (!$this->signedIn) {
            $account = $this->explicitAccount();

            if ($account === null) {
                return 'none';   // no such account (null / 0 / junk / missing / deleted) is not "a type of NULL"
            }

            $type = $account->type;
        } else {
            $type = Admin::user()?->type;
        }

        // the panels the features registered each name their kind (AuthenticateWeb::registerPortal)
        if (($kind = AuthenticateWeb::kindOwning($type)) !== null) {
            return $kind;
        }

        // the same single definition V2 uses; anything else (a type no panel owns) is 'none', not 'platform'
        return app(AdminRecordScope::class)->isUnrestrictedAccountType($type) ? 'platform' : 'none';
    }

    /** The live account row, or null when there is none - a missing account is NOT an account of type NULL. */
    private function explicitAccount(): ?object
    {
        if (!$this->adminId) {
            return null;
        }

        return \Illuminate\Support\Facades\DB::table('admin_users')->where('id', $this->adminId)->whereNull('deleted_at')->first(['type']);
    }
}
