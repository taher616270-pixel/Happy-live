<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support;

use App\Models\User;
use App\Services\BanGuard;
use App\Support\BanHooks;
use App\Support\BanRestrictions;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Services\RoomBanEnforcement;

/**
 * The bans of the voice rooms: the restrictions a panel operator can set (enter rooms, open a room, the mic) and what enforcing them does
 * in the room engine. The ban engine of the base is general; it learns these from this class, registered by the rooms' provider.
 */
final class RoomBans
{
    public const ENTER_ROOMS = 'enter_rooms';

    public const OPEN_ROOM = 'open_room';

    public const MIC = 'mic';

    public static function register(): void
    {
        $rooms = fn (\App\Domain\Services\BanEnforcer $enforcer): RoomBanEnforcement => new RoomBanEnforcement($enforcer);

        BanRestrictions::register('voice_rooms', self::ENTER_ROOMS, [
            'role' => 'blocks_room_entry',
            'icon' => 'fa-door-closed',
            'label' => 'entering rooms',
            'help' => 'Blocks the user from entering any voice room.',
            'sweep' => fn (\App\Domain\Services\BanEnforcer $enforcer, User $user, ?array $ban) => $rooms($enforcer)->keepOutOfRooms($user, $ban),
            'lifted' => fn (\App\Domain\Services\BanEnforcer $enforcer, User $user) => $rooms($enforcer)->liftedRoomEntry($user),
        ]);
        BanRestrictions::register('voice_rooms', self::OPEN_ROOM, ['label' => 'opening a room', 'icon' => 'fa-door-open', 'help' => 'Blocks the user from opening or creating a voice room.']);
        BanRestrictions::register('voice_rooms', self::MIC, [
            'icon' => 'fa-microphone-slash',
            'label' => 'taking the microphone',
            'help' => 'Blocks the user from taking a seat on the microphone in any room.',
            'sweep' => fn (\App\Domain\Services\BanEnforcer $enforcer, User $user, ?array $ban) => $rooms($enforcer)->dropFromSeats($user),
        ]);

        // the chat's writing ban (the chat registers the key) is carried by the rooms' chat-ban list: it is enforced inside the room
        $chatWrite = fn (\App\Domain\Services\BanEnforcer $enforcer, User $user) => $rooms($enforcer)->flagChatBan($user);
        BanRestrictions::enforce('voice_rooms', 'write', ['sweep' => $chatWrite, 'lifted' => $chatWrite]);

        // an account / device ban: out of every room (his own closed), the current-room marker cleared; lifted: the room-scoped engine bans are put back
        BanHooks::register('voice_rooms', 'full_ban', function (\App\Domain\Services\BanEnforcer $enforcer, User $user, ?array $ban = null) use ($rooms): void {
            self::engineBan($enforcer, $user, $ban);
            $rooms($enforcer)->removeFromRooms($user, closeOwn: true);
            User::whereKey($user->id)->update(['now_room_uid' => 0]);
        });
        BanHooks::register('voice_rooms', 'full_ban_sweep', function (\App\Domain\Services\BanEnforcer $enforcer, User $user, ?array $ban = null) use ($rooms): void {
            self::engineBan($enforcer, $user, $ban);
            $rooms($enforcer)->removeFromRooms($user, closeOwn: true);
        });
        BanHooks::register('voice_rooms', 'account_lifted', function (\App\Domain\Services\BanEnforcer $enforcer, User $user) use ($rooms): void {
            // the engine forgets the ban (clearing every engine row of him) before the room-scoped bans are put back
            $enforcer->step('engine unban', $user, function () use ($enforcer, $user) {
                $outcome = null;
                app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->unbanUser((string) $user->id, null, $outcome);
                $enforcer->assertDelivered($outcome, 'engine unban');
            });
            $rooms($enforcer)->reapplyRoomBans($user);
        });
        BanHooks::register('voice_rooms', 'panel_ban_applied', fn (User $user, array $ctx): array => (new RoomBanEnforcement(app(\App\Domain\Services\BanEnforcer::class)))->afterPanelBan($user, $ctx));
    }

    /**
     * The engine remembers the ban: a still-valid engine token cannot rejoin (refused at the next
     * token mint and by the participant-joined webhook). Idempotent, so the sweep re-sends it.
     *
     * @param  array<string, mixed>|null  $ban
     */
    private static function engineBan(\App\Domain\Services\BanEnforcer $enforcer, User $user, ?array $ban): void
    {
        $enforcer->step('engine ban', $user, function () use ($enforcer, $user, $ban) {
            $seconds = ($ban['expires_at_iso'] ?? null) === null
                ? null
                : max(1, \Illuminate\Support\Carbon::parse($ban['expires_at_iso'])->timestamp - now()->timestamp);
            $outcome = null;
            app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->banUser((string) $user->id, null, null, $seconds, $outcome);
            $enforcer->assertDelivered($outcome, 'engine ban');
        });
    }

    /**
     * The restriction that stops this user joining this room: their own room is "opening a room", anyone else's is "entering rooms" (#123).
     *
     * @return array<string, mixed>|null
     */
    public static function entryRestriction(BanGuard $guard, User $user, ?Room $room): ?array
    {
        // A name that is no room of ours starts a new engine room: that is opening one as much as entering it.
        if ($room === null) {
            return $guard->restriction($user, self::ENTER_ROOMS) ?? $guard->restriction($user, self::OPEN_ROOM);
        }

        $opening = (int) $room->uid === (int) $user->id;

        return $guard->restriction($user, $opening ? self::OPEN_ROOM : self::ENTER_ROOMS);
    }
}
