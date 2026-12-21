<?php

namespace Modules\GamesUtd\Jobs;

use App\Events\Ticker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** The big-win banner (`game.win.event`), published to the app-wide banner channel from the queue. */
class BroadcastGameWin implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** The keys of the banner: who (name, picture), how much, which game. */
    private const SHOWN = ['message', 'event', 'uName', 'uImage', 'coins', 'gImage'];

    /** @param array<string, mixed> $banner */
    public function __construct(private array $banner)
    {
    }

    public function handle(): void
    {
        // The channel is public, so it carries only what the banner draws.
        $content = (array) ($this->banner['messageContent'] ?? []);
        event(new Ticker(['messageContent' => array_intersect_key($content, array_flip(self::SHOWN))]));
    }
}
