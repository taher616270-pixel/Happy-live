<?php

namespace Modules\Banners\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Banners\Entities\BannerRequest;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Events\BannerRequestApproved;
use Modules\Banners\Events\BannerRequestRejected;
use Modules\Banners\Support\CountryBell;
use Modules\Banners\Support\Placements;
use Throwable;

/**
 * Approving or rejecting a request for a banner placement - the state machine, and nothing about money.
 *
 * A decision is taken once: under lockForUpdate, inside one transaction with the status flip, only from PENDING (first decider wins,
 * a replay or a double click is turned away with no side effect, and a reject can never follow an approve). Approving also puts the
 * banner on show in that same transaction, so a request is never "approved" without its display (when the display cannot be written
 * the approval is undone and the request is rejected instead (a rejection gives no coin back), see BannerPlacementNotApplied).
 *
 * The coins are not here. Banners does not know who paid or from which wallet. A decision is told after the commit (BannerRequestApproved / BannerRequestRejected, with
 * what was paid, for the record) and the account that filed it is rung (CountryBell). No coin is given back by a rejection, to anybody (owner 2026-11-12). A listener that is
 * missing leaves the decision standing; a listener that throws never undoes it (it is logged here).
 */
class BannerRequestDecisions
{
    /** @return BannerRequest|null the decided request, or null when it was not pending any more */
    public function approve(int $id, int $decidedById, string $decidedByName): ?BannerRequest
    {
        $decidedAt = Carbon::now()->format('Y-m-d H:i:s.u');

        try {
            $request = DB::transaction(function () use ($id, $decidedAt, $decidedById) {
                $row = BannerRequest::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($row->status !== 'pending') {
                    return null;
                }

                $row->update(['status' => 'approved', 'decided_at' => $decidedAt, 'decided_by_id' => $decidedById]);
                $this->putOnShow($row);

                return $row;
            });
        } catch (BannerPlacementNotApplied $e) {
            // the approval was rolled back with the failed write: the request is pending again. It is never left "approved" without
            // its time on show: it is rejected (no coin is given back) and the decider is told
            Log::error('Banner request ' . $id . ' could not be put on show, rejecting it: ' . $e->getMessage());
            $this->reject($id, $decidedById, $decidedByName);

            throw $e;
        }

        if ($request) {
            $this->announce(new BannerRequestApproved(
                (int) $request->id, (int) $request->home_carousel_id, (int) $request->user_id, (int) $request->coins_deducted,
                $this->hoursOf($request), (string) $request->notes, $decidedById, $decidedByName, $decidedAt,
            ));
        }

        return $request;
    }

    /** @return BannerRequest|null the decided request, or null when it was not pending any more */
    public function reject(int $id, int $decidedById, string $decidedByName): ?BannerRequest
    {
        $decidedAt = Carbon::now()->format('Y-m-d H:i:s.u');

        $request = DB::transaction(function () use ($id, $decidedAt, $decidedById) {
            $row = BannerRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'pending') {
                return null;
            }

            // when and by whom is written WITH the decision
            $row->update(['status' => 'rejected', 'decided_at' => $decidedAt, 'decided_by_id' => $decidedById]);

            return $row;
        });

        if ($request) {
            $this->announce(new BannerRequestRejected(
                (int) $request->id, (int) $request->home_carousel_id, (int) $request->user_id, (int) $request->coins_deducted,
                $this->hoursOf($request), (string) $request->notes, $decidedById, $decidedByName, $decidedAt,
                (int) $request->paid_round, $request->payer_type, $request->payer_id === null ? null : (int) $request->payer_id,
            ));
        }

        return $request;
    }

    private function hoursOf(BannerRequest $request): int
    {
        return (int) ($request->hours ?? 1);
    }

    /**
     * Puts the paid hours on the banner: a placement that is still running is lengthened from its CURRENT end by exactly the hours that
     * were paid (never recomputed from its start: a placement counted in months is not 720-hour months), any other is started now.
     * What was written is read back; anything that is not exactly the end that was meant is a failure, never a silent success.
     *
     * @throws BannerPlacementNotApplied
     */
    private function putOnShow(BannerRequest $request): void
    {
        $banner = $request->homeCarousel;
        $displayType = preg_replace('/^display_/', '', (string) $request->notes);
        $hours = $this->hoursOf($request);
        $now = now();

        // a place no installed feature announces (a retired one, or one whose feature is not installed) shows nothing: the request is not approved
        // for a time that would be paid for and never seen, it is rejected
        if (! in_array($displayType, Placements::ids(), true)) {
            throw new BannerPlacementNotApplied("the place '{$displayType}' is not offered by any installed feature");
        }

        if (! $banner || ! $banner->update(['enable' => 1])) {
            throw new BannerPlacementNotApplied('the banner could not be enabled');
        }

        // two admins approving two paid requests for the same banner and place at once must not both lengthen from the same old end (one
        // of the two would be lost): the banner row is locked first (it also serialises the case where the display row does not exist yet),
        // then the display row, and the display is read only after both locks are held. The request row is locked by the caller.
        $banner::whereKey($banner->getKey())->lockForUpdate()->first();
        $display = HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', $displayType)->lockForUpdate()->first();

        if ($display && ! $display->end_at && (int) $display->status) {
            // a placement with no end is already running for good: the paid hours add to nothing, the display is left exactly as the admin made it
            $end = Placements::ceiling($now->copy()->addHours($hours));
            $display->refresh();
            if ($display->end_at || ! (int) $display->status) {
                throw new BannerPlacementNotApplied('the placement with no end was changed under the approval');
            }
            $this->recordPaidUntil($request, $end);

            return;
        }

        if ($display && $display->end_at && Carbon::parse($display->end_at)->isFuture()) {
            $oldEnd = Carbon::parse($display->end_at);
            $end = Placements::ceiling($oldEnd->copy()->addHours($hours));
            if (! $end->greaterThan($oldEnd)) {
                throw new BannerPlacementNotApplied('the placement is at its latest possible end already');
            }
            $applied = $display->update([
                'status' => 1,
                'duration' => intdiv($end->getTimestamp() - Carbon::parse($display->created_at)->getTimestamp(), 3600),
                'duration_unit' => 'hours',
                'end_at' => $end,
            ]);
        } elseif ($display) {
            $end = Placements::ceiling($now->copy()->addHours($hours));
            $applied = $display->update([
                'status' => 1,
                'duration' => $hours,
                'duration_unit' => 'hours',
                'created_at' => $now,
                'end_at' => $end,
            ]);
        } else {
            $end = Placements::ceiling($now->copy()->addHours($hours));
            $display = HomeCarouselDisplay::create([
                'home_carousel_id' => $banner->id,
                'display_type' => $displayType,
                'duration' => $hours,
                'duration_unit' => 'hours',
                'status' => 1,
                'created_at' => $now,
                'end_at' => $end,
            ]);
            $applied = $display->exists;
        }

        $written = $applied ? HomeCarouselDisplay::find($display->getKey()) : null;
        if (! $written || ! (int) $written->status || ! $written->end_at || Carbon::parse($written->end_at)->getTimestamp() !== $end->getTimestamp()) {
            throw new BannerPlacementNotApplied('the placement was not written as ending at ' . $end->toDateTimeString());
        }

        $this->recordPaidUntil($request, $end);
    }

    /** what the country paid for ends where the placement it bought ends (or, for a placement with no end, when the paid hours are over): from here on it protects the placement until then */
    private function recordPaidUntil(BannerRequest $request, Carbon $end): void
    {
        if (! $request->forceFill(['paid_until' => $end->format('Y-m-d H:i:s')])->save()) {
            throw new BannerPlacementNotApplied('the end of what was paid for could not be recorded');
        }
    }

    /** after the commit; what a listener does can neither undo the decision nor turn its answer into a failure */
    private function announce(BannerRequestApproved|BannerRequestRejected $event): void
    {
        try {
            event($event);
        } catch (Throwable $e) {
            Log::error('Banner request decision committed but a listener of ' . $event::class . ' failed: ' . $e->getMessage(), [
                'request_id' => $event->requestId,
            ]);
        }

        // the bell of the account that filed it, through the feature call of whoever draws that bell (nobody: nothing rings)
        try {
            CountryBell::tell($event);
        } catch (Throwable $e) {
            Log::error('Banner request decision committed but its bell failed: ' . $e->getMessage(), ['request_id' => $event->requestId]);
        }
    }
}
