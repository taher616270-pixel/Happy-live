<?php

namespace Modules\Family\Jobs;

use Modules\Family\Events\FeatureNotificationRequested;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * The family's level-up message: raises the plain-data event the family's own listener answers (each member gets the message).
 * It was the FAMILY case of the base job SendCustomOfficialMessageToUser.
 */
class SendFamilyLevelUpNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private int $familyId)
    {
    }

    public function handle(): void
    {
        event(new FeatureNotificationRequested('families', 'level-upgrade', ['family_id' => $this->familyId]));
    }
}
