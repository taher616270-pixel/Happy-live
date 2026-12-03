<?php

namespace Modules\Chat\Jobs;

use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendChatNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public string $event,
        public array $userIds,
        public array $vars = [],
        public array $opts = [],
        public ?User $sender = null,
    ) {
    }

    public function handle(): void
    {
        $opts = ['channels' => ['push']] + $this->opts;
        if ($this->sender !== null) {
            $opts['user'] = $this->sender;
        }
        Notifier::sendSafely($this->event, $this->userIds, $this->vars, $opts);
    }
}
