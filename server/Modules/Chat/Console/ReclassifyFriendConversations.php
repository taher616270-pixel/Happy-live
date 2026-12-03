<?php

namespace Modules\Chat\Console;

use App\Support\FeatureCalls;
use Illuminate\Console\Command;
use Modules\Chat\Entities\ChatRoom;

class ReclassifyFriendConversations extends Command
{
    protected $signature = 'chat:reclassify-friends
                            {--apply : Write the change (without it nothing is written)}
                            {--chunk=500 : Number of conversations read per batch}';

    protected $description = 'Put back to guest every friends conversation whose two people are not friends (friendship is a request and an accept); dry-run by default, safe to repeat';

    public function handle(): int
    {
        if (! FeatureCalls::has('social.is_friend')) {
            $this->error('The profile is not installed, so friendship cannot be read. Nothing was changed.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $seen = 0;
        $wrong = 0;

        ChatRoom::query()->where('type', 'friends')->whereNotNull('user_id2')->select(['id', 'user_id', 'user_id2'])
            ->chunkById(max(1, (int) $this->option('chunk')), function ($rooms) use ($apply, &$seen, &$wrong) {
                $ids = [];
                foreach ($rooms as $room) {
                    $seen++;
                    if (! FeatureCalls::call('social.is_friend', false, (int) $room->user_id, (int) $room->user_id2)) {
                        $ids[] = $room->id;
                    }
                }
                $wrong += count($ids);
                if ($apply && $ids !== []) {
                    ChatRoom::query()->whereIn('id', $ids)->where('type', 'friends')->update(['type' => 'guest']);
                }
            });

        $this->info(($apply ? 'Changed' : 'Would change')." $wrong of $seen friends conversations to guest.");
        if (! $apply) {
            $this->line('Dry run. Add --apply to write.');
        }

        return self::SUCCESS;
    }
}
