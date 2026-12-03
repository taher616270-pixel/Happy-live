<?php

namespace Modules\Profile\Social\Listeners;

use App\Events\Users\ProfileOpened;
use App\Models\User;
use Modules\Profile\Social\Services\EloquentProfileVisits;

/** The base says a profile was opened; the visit is kept by the one rule (see ProfileOpened and EloquentProfileVisits::visit). Nobody looks at his own profile for the list. */
class RecordProfileVisit
{
    public function __construct(private readonly EloquentProfileVisits $visits)
    {
    }

    public function handle(ProfileOpened $event): void
    {
        if ($event->viewerId === $event->userId) {
            return;
        }

        match ($event->how) {
            ProfileOpened::QUEUE => $this->visits->queueVisit($event->viewerId, $event->userId),
            // the v2 screen and the plain profile read are one rule with the queued one: only the moment it runs differs
            ProfileOpened::RECORD, ProfileOpened::LOG => $this->record($event),
            default => null,
        };
    }

    private function record(ProfileOpened $event): void
    {
        $visitor = User::find($event->viewerId);
        $user = User::find($event->userId);

        if ($visitor !== null && $user !== null) {
            $this->visits->recordVisit($visitor, $user);
        }
    }
}
