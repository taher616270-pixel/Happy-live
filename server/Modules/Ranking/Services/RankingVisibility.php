<?php

namespace Modules\Ranking\Services;

use App\Support\FeatureCalls;
use App\Models\User;
use Modules\Ranking\Ports\ScoreVisibility;
use Illuminate\Support\Facades\Cache;

/**
 * Who is allowed to read an absolute ranking score.
 *
 * A leaderboard row publishes what a person collected. Shipping that number for
 * every row told the whole platform how much every single user earned today,
 * this week and this month, so the score is now opt-in per row and the decision
 * is made here, on the server, before the row is serialised:
 *
 *   - the viewer's own row - they already know their own number;
 *   - hosts of an agency the viewer owns or manages, which the owner asked for
 *     explicitly so agency dashboards keep working.
 *
 * Every other row is serialised with no score key at all - not zero, not masked,
 * absent - so there is nothing on the wire to read.
 *
 * The admin panel's own grids read the database and never pass through this
 * gate. The one panel page that shows a board (Ranking > Ranking board) goes
 * through the same service as the API and asks for seesEverything(): a staff
 * member holding `ranking.board.view` reads every total, which the page itself
 * guards with that permission.
 *
 * Resolve it through the container, which binds it `scoped` in
 * AppServiceProvider: one instance per request, and Octane resets scoped
 * instances between requests so one viewer's grants never serve another's.
 */
final class RankingVisibility implements ScoreVisibility
{
    /** Memoised result of managedAgencyIds(). */
    private ?array $agencyIds = null;

    private function __construct(
        private readonly ?int $viewerId,
        private readonly bool $everything = false,
    ) {
    }

    public static function forViewer(User|int|null $viewer): self
    {
        return new self($viewer instanceof User ? (int) $viewer->id : $viewer);
    }

    /** The panel's reader: nobody's own row, every total visible (only the board page behind `ranking.board.view` asks for it). */
    public static function seesEverything(): self
    {
        return new self(null, true);
    }

    public function isSelf(int|string|null $memberId): bool
    {
        return $this->viewerId !== null
            && $memberId !== null
            && (int) $memberId === $this->viewerId;
    }

    /**
     * @param  int|string|null  $memberAgencyId  the ranked user's users.agency_id
     */
    public function maySeeScoreOf(int|string|null $memberId, int|string|null $memberAgencyId = null): bool
    {
        return $this->everything || $this->isSelf($memberId) || $this->maySeeAgencyScore($memberAgencyId);
    }

    /** The agency board ranks agencies, not users: same grant, keyed by agency. */
    public function maySeeAgencyScore(int|string|null $agencyId): bool
    {
        if ($this->everything) {
            return true;
        }

        return $agencyId !== null
            && (int) $agencyId !== 0
            && in_array((int) $agencyId, $this->managedAgencyIds(), true);
    }

    /**
     * Agencies the viewer owns or is a requestManger of.
     *
     * Asked of the agencies feature (the agency.managed_ids feature call) behind a
     * short cache: the ranking boards are a hot path and agency ownership changes
     * on a human timescale, so a few minutes of staleness on "may I see my own
     * hosts' numbers" costs nothing while an uncached pair of queries per board
     * request costs a lot.
     *
     * @return array<int, int>
     */
    private function managedAgencyIds(): array
    {
        if ($this->agencyIds !== null) {
            return $this->agencyIds;
        }

        if ($this->viewerId === null) {
            return $this->agencyIds = [];
        }

        return $this->agencyIds = Cache::remember(
            'ranking:visibility:agencies:' . $this->viewerId,
            300,
            // the agencies feature answers (a server without it: none, so no foreign score is ever shown)
            fn () => array_values(array_unique(array_map('intval', FeatureCalls::call('agency.managed_ids', [], (int) $this->viewerId))))
        );
    }
}
