<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Jobs;

use App\Models\Ban;
use App\Models\User;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\NotificationTypes;
use App\Support\Avatar;
use App\Support\FeatureCalls;
use App\Support\Identity\UserNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Modules\Profile\Social\Api\Social;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomBlacklist;
use Modules\VoiceRooms\Entities\RoomVisitor;
use Modules\VoiceRooms\Support\RoomBans;
use Modules\VoiceRooms\Support\VipRoomPrivileges;

/**
 * Tells the followers of an audio room's owner that he is in his room: a push, no inbox row. One job reads one page of followers and queues the next
 * page after itself, so however many follow him there is one page on the queue at a time, on the queue the workers take last.
 */
final class TellFollowersRoomIsOpen implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const EVENT = 'voice_rooms.owner_opened';

    public const QUEUE = 'notification_heavy';

    public const PAGE = 500;

    /** phones in one push job */
    private const PUSH = 100;

    private const SECONDS_BETWEEN_PAGES = 5;

    /** a page that waited longer on the queue is old news */
    private const LATE_SECONDS = 600;

    private const LEAST_QUIET_MINUTES = 15;

    /** the profile's switch for news from the people one follows: whoever closed it closed this too */
    private const FOLLOWED_NEWS_TYPE = 'profile_followers_news';

    public int $tries = 1;

    public function __construct(public int $roomId, public int $ownerId, public int $dueAt, public int $afterFollowerId = 0)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(): void
    {
        if (now()->timestamp - $this->dueAt > self::LATE_SECONDS) {
            return;
        }
        $room = Room::query()->find($this->roomId);
        $owner = User::query()->find($this->ownerId);
        if (! $room || ! $owner || ! $this->isOpenForNews($room, $owner)) {
            return;
        }
        if ($this->afterFollowerId === 0 && ! Cache::add(self::quietKey($this->roomId), 1, self::quietMinutes() * 60)) {
            return;
        }

        /** @var array<int, int|string|null> $page user id => public number */
        $page = Social::graph()->followersOf($this->ownerId)
            ->reorder('users.id')
            ->where('users.id', '>', $this->afterFollowerId)
            ->where('users.is_logout', 0)
            ->whereNotNull('users.notification_id')
            ->where('users.notification_id', '!=', '')
            ->limit(self::PAGE)
            ->pluck(UserNumber::column(), 'users.id')
            ->all();

        foreach (array_chunk($this->readers($page), self::PUSH) as $ids) {
            Notifier::sendSafely(self::EVENT, $ids, [
                'owner' => (string) $owner->name,
                'room' => trim((string) $room->room_name) !== '' ? (string) $room->room_name : (string) $owner->name,
            ], [
                'channels' => ['push'],
                'data' => [
                    'room_id' => (string) $this->roomId,
                    'owner_id' => (string) $this->ownerId,
                    'image' => ($picture = Avatar::of($owner)) === null ? '' : (string) getImagePath($picture),
                    'tag' => 'room-open-' . $this->roomId,
                ],
            ]);
        }

        if (count($page) === self::PAGE) {
            self::dispatch($this->roomId, $this->ownerId, now()->timestamp + self::SECONDS_BETWEEN_PAGES, (int) array_key_last($page))
                ->delay(now()->addSeconds(self::SECONDS_BETWEEN_PAGES));
        }
    }

    private function isOpenForNews(Room $room, User $owner): bool
    {
        return (int) $room->uid === (int) $owner->id
            && $room->type === 'audio'
            && (int) $room->room_status !== 2
            && $this->isInside($room, $owner)
            && ! VipRoomPrivileges::hiddenRoom($owner->id)
            && ! VipRoomPrivileges::anonymous($owner->id);
    }

    /**
     * Leaving writes 0; null is the minute's clean-up, which can run between his entry and the engine seeing him: the visitors then answer. The stored
     * value is read because the model answers null for both, and a person who just left is still among the visitors until the next clean-up.
     */
    private function isInside(Room $room, User $owner): bool
    {
        $stored = $owner->getRawOriginal('now_room_uid');

        return $stored === null
            ? RoomVisitor::query()->where('room_id', $room->id)->where('user_id', $owner->id)->exists()
            : (int) $stored === (int) $room->id;
    }

    /**
     * Of a page of followers, those who may enter the room and want to hear about it.
     *
     * @param  array<int, int|string|null>  $page
     * @return list<int>
     */
    private function readers(array $page): array
    {
        $ids = array_keys($page);
        if ($ids === []) {
            return [];
        }
        $numbers = array_map('strval', array_filter($page, fn ($number): bool => $number !== null && $number !== ''));

        $bans = Ban::query()->active()
            ->where(fn ($q) => $q->whereIn('type', ['normal', 'device'])
                ->orWhere(fn ($q) => $q->where('type', 'restriction')->where('restriction', RoomBans::ENTER_ROOMS)))
            // a row written before bans.user_id was filled names the person by his public number only
            ->where(fn ($q) => $q->whereIn('user_id', $ids)
                ->orWhere(fn ($q) => $q->whereNull('user_id')->whereIn('uid', array_values($numbers))))
            ->get(['user_id', 'uid']);

        return array_values(array_diff(
            $ids,
            [$this->ownerId],
            $bans->pluck('user_id')->filter()->map(fn ($id): int => (int) $id)->all(),
            array_keys(array_intersect($numbers, $bans->whereNull('user_id')->pluck('uid')->map(fn ($uid): string => (string) $uid)->all())),
            RoomBlacklist::query()->where('room_id', $this->roomId)->whereIn('user_id', $ids)->valid()->pluck('user_id')->all(),
            FeatureCalls::call('profile.blocked_ids', [], $this->ownerId),
            NotificationTypes::lockedUserIds($ids, self::FOLLOWED_NEWS_TYPE),
        ));
    }

    public static function quietKey(int $roomId): string
    {
        return "voice_rooms:owner_opened:{$roomId}";
    }

    private static function quietMinutes(): int
    {
        return max(self::LEAST_QUIET_MINUTES, (int) config('rooms.owner_opened_quiet_minutes', 60));
    }
}
