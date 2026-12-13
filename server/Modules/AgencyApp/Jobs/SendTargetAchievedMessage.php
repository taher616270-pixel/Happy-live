<?php

namespace Modules\AgencyApp\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\AgencyApp\Services\AgencyNotifier;

/** The push and the official message that tell a host his monthly target was achieved (it was the TARGET case of the base job SendCustomOfficialMessageToUser). */
class SendTargetAchievedMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private int $id)
    {
    }

    public function handle(): void
    {
        app(AgencyNotifier::class)->target($this->id);
    }
}
