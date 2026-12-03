<?php

namespace App\Services;

use App\Support\Counters\UnreadCounters;
use App\Models\User;
use App\Models\Config;
use App\Helpers\Common;
use App\Helpers\UserCommon;
use App\Models\OfficialMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\UserCounter;
use App\Events\UnreadCounterGroup;
use App\Events\UnreadCounterIndividual;

class UserCounterServices
{
    public function UpgradeDateForType(User $user, $type = null, ?\DateTimeInterface $at = null)
    {
        return UserCounter::updateOrCreate(
            [
                'user_id' => $user->id,
                'type' => $type,
            ],
            [
                'date' => $at ?? now(),
            ]
        );
    }


    public function getUserCountsV2(User $user, array $types = []): array
    {
        $query = UserCounter::select(["id", "type", "date", "user_id"])
            ->where("user_id", $user->id);

        if (!empty($types)) {
            $query->whereIn("type", $types);
        }

        $counters = $query->get();

        $results = [];

        $grouped = $counters->groupBy('type');

        foreach ($types as $type) {
            $items = $grouped->get($type, collect());
            $count = 0;
            if ($type === 'system_message') {
                // the inbox badge needs no watermark row: it counts the unread rows the list shows
                $count = $this->getCountByType($user, $type);
            } else {
                foreach ($items as $counter) {
                    $count = $this->getCountByType($user, $type, $counter->date);
                }
            }

            $results[$type] = $count;
        }

        return $results;
    }
    /**
     * Get the count of specified type.
     *
     * @param User $user
     * @param string $type
     * @param string $date
     * @return int
     */
    public function getCountByType(User $user, string $type, string $date = null)
    {
        switch ($type) {
            case "system_message":
                // the badge counts what the list shows unread (OfficialMessageInbox); read_all clears it
                return \App\Support\OfficialMessageInbox::unreadCount((int) $user->id, 1);
            default:
                // the other badges are the installed features' (UnreadCounters); a type nobody registered counts 0
                return app(UnreadCounters::class)->count($type, $user, $date);
        }
    }

    /** @param array<string,mixed> $extra more keys of the payload the app receives next to type and counter */
    public function eventUser(User $user, $type = null, $counter = null, array $extra = [])
    {
        try {
            event(new UnreadCounterIndividual($type, $user, $counter, $extra));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function eventUsers($type = null, $counter = null)
    {
        try {
            event(new UnreadCounterGroup($type, $counter));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }
}
