<?php

namespace Modules\Events\Services;

use Modules\Events\Ports\EventRewardReports;

class ReportService
{
    public function __construct(private readonly EventRewardReports $eventRewards) {}

    /** the events feature's prize list, through the EventRewardReports port (the Null default lists nothing) */
    public function eventReports($request): array
    {
        return $this->eventRewards->list(
            (string) $request->type,
            $request->id !== null ? (int) $request->id : null,
            (int) ($request->per_page ?? 15),
            (int) ($request->page ?? 1),
        );
    }

    /** takes a prize back through the port: false = the prize is left standing (the Null default never says "reclaimed") */
    public function returnReward($request): bool
    {
        return $this->eventRewards->reclaim((string) $request->input('type'), (int) $request->input('reward_id'));
    }
}
