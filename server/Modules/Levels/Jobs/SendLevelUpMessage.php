<?php

namespace Modules\Levels\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Levels\Services\LevelNotifier;

/** The push and the official message that tell a user his sender or received level went up (it was the SENDER_LEVEL / RECEIVED_LEVEL cases of the base job SendCustomOfficialMessageToUser). */
class SendLevelUpMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const SENDER = 'sender';
    public const RECEIVED = 'received';

    public function __construct(private int $id, private string $side)
    {
    }

    public function handle(): void
    {
        $notifier = app(LevelNotifier::class);

        match ($this->side) {
            self::RECEIVED => $notifier->receiverLevel($this->id),
            self::SENDER => $notifier->senderLevel($this->id),
        };
    }
}
