<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Contracts;

use App\Models\User;
use App\Support\Scope\PortalScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * P-agency (K2/U4): what the base user screens and pickers need to know of agencies, BDs and shipping agencies, as plain answers, so
 * they never name the agencies feature's models. The agencies feature registers its implementation in Modules\AgencyApp\Support\AgencyDirectories;
 * the features that require agencies call it directly, the others ask the agency.* feature calls (with their own default at the call site).
 *
 * Picker rows everywhere: ['name' => string, 'id' => int] (the selectRaw the pickers always had), paginated as the API pages them.
 */
interface AgencyDirectory
{
    /** does this user own (app_owner_id) a host agency: the user type cannot be changed away while he does */
    public function ownsAgency(int $userId): bool;

    /** the type of a LIVE (not soft-deleted) agency: 1 = host agency, 2 = charge (shipping) agency; null for a missing or deleted one */
    public function liveType(int $agencyId): ?int;

    /** does this user own (app_owner_id) a LIVE charge (shipping) agency, type 2; a soft-deleted one does not count */
    public function ownsChargeAgency(int $userId): bool;
    /**
     * The ids of the agencies this user owns (app_owner_id, a deleted one does not count) or is a requestManger of: whose hosts'
     * ranking scores he may read. [] when he has none, or when there is no agencies feature.
     *
     * @return list<int>
     */
    public function managedAgencyIds(int $userId): array;

    /** BD picker (every BD) */
    public function bds(string|int|null $key, int $page, int $perPage): LengthAwarePaginator;

    /** BD picker limited to these countries */
    public function bdsInCountries(array $countryIds, string|int|null $key, int $page, int $perPage): LengthAwarePaginator;

    /** shipping-agency picker; [] = no country limit */
    public function shippingAgencies(string|int|null $key, int $page, int $perPage, array $countryIds = []): LengthAwarePaginator;

    /** host-agency picker */
    public function hostAgencies(string|int|null $key, int $page, int $perPage): LengthAwarePaginator;

    /**
     * The ids of the agencies the portal account behind $scope owns or reaches, as a one-column subquery (select id): a BD's users are the users
     * whose agency_id is in it. FAIL CLOSED: with no agencies feature the subquery matches nothing, so a BD reaches nobody.
     */
    public function ownedAgencyIdsQuery(PortalScope $scope): QueryBuilder|\Illuminate\Database\Eloquent\Builder;

    /** the agency card of a row of the portal's users list; '' when the user has no agency (or there is no agencies feature) */
    public function agencyCard(User $user): string;

    /**
     * One page of the host agencies in these countries (the agencies tab of a country or a region account), as models: id, name, img, owner,
     * country_id... Empty when there are none or there is no agencies feature.
     *
     * @param  list<int>  $countryIds
     */
    public function pageInCountries(array $countryIds, int $perPage, string $pageName, bool $withOwner = false, bool $newestFirst = true): LengthAwarePaginator;

    /**
     * The host agency with this id as a model (to read and to save), or null: none, or there is no agencies feature. The charging
     * agent's card endpoint edits the host agency of the same owner through it.
     */
    public function hostAgencyById(int $id): ?\Illuminate\Database\Eloquent\Model;

    /** The card of an agency (a shipping or a host agency) as the charging agent's endpoint answers it; an empty card with no agencies feature. */
    public function agencyCardResource(\Illuminate\Database\Eloquent\Model $agency): \Illuminate\Http\Resources\Json\JsonResource;

    /** The average wallet (agencies.coins) of the host agencies the $scope narrows (the dashboard's card); null with no agencies feature. */
    public function averageHostAgencyCoins(?\Closure $scope = null): ?float;
    /**
     * Is this user a charge (shipping) agency's owner: the app owner of a live type 2 agency (users.type_user is a label, not read). The
     * monthly charge events (charge tiers, charge king) refuse them. False with no agencies feature: nobody is one.
     */
    public function isChargeAgent(User $user): bool;

    /** a users query narrowed to everyone who is NOT a charge agent; the query itself, untouched, with no agencies feature */
    public function withoutChargeAgents(\Illuminate\Database\Eloquent\Builder $users): \Illuminate\Database\Eloquent\Builder;

    /** the next tier of the diamonds ladder in force, above this many diamonds (the charge king's role answer); null when there is none */
    public function nextLadderDiamonds(int $diamonds): ?int;
}
