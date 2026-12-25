<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Mints the token a person joins a room with: the engine credentials check, the layout downgrade, the granted role, the ban gate, the
 * identity attributes, the engine call and its answers.
 */
final class StreamTokenMinter
{
    public function __construct(private readonly StreamRoleResolver $roles, private readonly StreamClientHints $hints) {}

    public function mint(Request $request)
    {
        $user = $request->user();
        $identity = (string) $user->id;
        // users.name is nullable, and users.uid is not a uid string - the
        // observer draws it as a random 7-digit number. Falling back to it
        // painted that number as the display name in every room a nameless
        // user entered. The engine's own policy is a missing name goes
        // as null on both fields, never the identity, and the kit draws an
        // icon in its place; generateStreamToken drops a falsy name from the
        // payload, so leaving it empty is exactly that.
        $name = $user->name;

        // Voice-engine credentials are per-install and empty until the operator
        // fills them in. Say so explicitly here rather than letting the token
        // request fail with a generic 500 the client shows as "something went
        // wrong" — this is the exact point a fresh white-label breaks on room open.
        $streamData = app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->streamData();
        if (empty($streamData['app_id']) || empty($streamData['server_secret'])) {
            return Common::apiResponse(
                false,
                'Voice engine is not configured yet. Set the UTD Stream credentials (App ID + Server Secret) in the admin settings before opening rooms.',
                null,
                503
            );
        }

        $extra = $request->only(['room_owner_id', 'seat_count', 'seat_mode', 'host_seat', 'mode_id', 'os', 'device_model', 'os_version', 'app_version']);

        $extra = array_merge($extra, $this->hints->extras($request, $user));

        // The in-room layout switch talks to the engine directly
        // (POST /rooms/:name/seats/setup from the kit), so this mint is the only
        // place WE see a layout id on the live path. A switched-off mode is
        // downgraded to the room's default layout instead of refused: refusing
        // would lock the host out of a room that is already stored in that mode,
        // and the point of the switch is to stop the layout, not the room.
        //
        // An id that is not exactly a catalogue key is downgraded too. enabled()
        // answers "open" for anything it does not know, so "05", "5.0", "+5",
        // "42" or "cinema" walked past a closed mode 5 to the engine.
        //
        // Audio rooms only: live streams have no room modes,
        // so no Room Modes switch may touch a streaming token.
        $modeId = $request->input('mode_id');
        if ($request->service === 'rooms' && $request->filled('mode_id') && (
            !isset(\Modules\VoiceRooms\Services\RoomModeService::modes()[$modeId])
            || !\Modules\VoiceRooms\Services\RoomModeService::enabled($modeId)
        )) {
            $fallback = \Modules\VoiceRooms\Services\RoomModeService::defaultMode();
            $extra['mode_id'] = $fallback;
            // The seat count is the fallback LAYOUT's, the number the engine sets the grid up with for that mode id. It is never counted from the
            // room_microphones table: in production that table is not the room's seat state (the seats live in the engine, the table is a
            // mirror that is empty, and change_room_mode leaves one row), so a count of it told a host's room it had one seat.
            $extra['seat_count'] = \Modules\VoiceRooms\Services\RoomModeService::seats($fallback);
        }

        // Role and owner come from the room row, never from the request:
        // the client's values used to reach the engine as sent, so any user
        // could join any room as its host.
        $room = app(\Modules\VoiceRooms\Domain\Services\RoomOccupancyReconciler::class)->resolveRoom($request->room_name);
        // The kit joins with this token, so a panel ban on entering or opening
        // rooms has to hold here.
        $banGuard = app(\App\Services\BanGuard::class);
        if ($ban = \Modules\VoiceRooms\Support\RoomBans::entryRestriction($banGuard, $user, $room)) {
            return $banGuard->restrictionRefusal($ban);
        }

        // A person the room put out (a ban, or a kick whose minutes are not over) gets no token for that room, whatever the engine knew:
        // the engine's ban can be missing (its call failed), our list is the one that always has it. The owner is never refused.
        // by the room's own type, never by the `service` the client names
        if ($room && $room->type === 'audio' && (int) $room->uid !== (int) $user->id
            && app(\Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class)->isBlacklisted((int) $room->id, (int) $user->id)) {
            return Common::apiResponse(
                false,
                'You have been banned from this room',
                ['code' => UtdStreamController::REFUSAL_USER_BANNED],
                403
            );
        }

        if ($room && ! \Modules\VoiceRooms\Support\RoomDoor::isOpenTo($room, $user)) {
            return Common::apiResponse(false, __('The room is locked, please enter the password'), ['code' => 'room_locked'], 409);
        }

        $role = $this->roles->grantedRole($room, (int) $user->id, $request->role);
        if ($request->service === 'rooms') {
            // The seat layout is the room owner's decision: only the granted host may ask for one. Anyone else's values are dropped, so a guest cannot
            // set the number of seats of a room the engine opens for him.
            if ($role !== 'host') {
                unset($extra['mode_id'], $extra['seat_count'], $extra['seat_mode'], $extra['host_seat']);
            }
            if ($room) {
                $extra = $this->withSavedLayout($extra, $room);
            }
        }
        unset($extra['room_owner_id']);
        if ($room) {
            $extra['room_owner_id'] = (string) $room->uid;
        }

        // The identity the room shows next to the person (their picture, name, level, badges), written into the engine from here
        // so no viewer has to read it over HTTP. [] while the base switch or the rooms' own send switch is closed (it is, until it is opened).
        $attributes = $request->service === 'streaming' ? [] : \App\Support\IdentityAttributes::forToken((int) $user->id, app(\Modules\VoiceRooms\Services\RoomIdentitySink::class));
        if ($attributes !== []) {
            $extra['attributes'] = $attributes;
        }

        $outcome = null;
        $engine = app(\Modules\VoiceRooms\Contracts\StreamEngine::class);
        $result = $engine->generateStreamToken(
            $identity,
            $request->room_name,
            $name,
            $role,
            null,
            $extra,
            $outcome
        );

        // One bad attribute makes the engine refuse the whole token (422, param "attributes"). The values were checked against its limits
        // before they left, so this is the second line: the person must still get in, so ask again without them.
        if (isset($extra['attributes']) && ($outcome['status'] ?? null) === 422 && is_array($result) && ($result['param'] ?? null) === 'attributes') {
            Log::error('UTD-STREAM token refused the identity attributes, minted without them', [
                'user_id' => $user->id,
                'code' => $result['code'] ?? null,
                'keys' => array_keys($extra['attributes']),
            ]);
            unset($extra['attributes']);
            $outcome = null;
            $result = $engine->generateStreamToken($identity, $request->room_name, $name, $role, null, $extra, $outcome);
        }

        // A refusal arrives as a non-empty JSON body, so `$result` is truthy for
        // it: without the delivery verdict a 403 was answered to the app as
        // `200 {"success":true,"data":{"message":"User is banned"}}`. The app saw
        // a response with no token, fell back to the kit's own app_key mint, and
        // the engine refused THAT for an unrelated reason — so a banned user was
        // told the service was unavailable and left sitting in an empty room.
        if (!$result || ($outcome['delivered'] ?? false) !== true) {
            // The engine names every /token refusal now: a 403 carries a
            // machine-readable `code`. Only `user_banned` is about this person.
            // The others — room_type_disabled, streaming_disabled,
            // appkey_identity_mint_disabled — are project configuration, not a
            // verdict on the user, so they stay the generic failure.
            //
            // No `code`, no ban: we never fall back to matching the message
            // text, which the engine is free to reword or translate.
            if (($outcome['status'] ?? null) === 403
                && is_array($result)
                && ($result['code'] ?? null) === UtdStreamController::REFUSAL_USER_BANNED) {
                return Common::apiResponse(
                    false,
                    'You have been banned from this room',
                    ['code' => UtdStreamController::REFUSAL_USER_BANNED],
                    403
                );
            }

            // The one place a refused or unreachable engine turns into a bare 500: say why in the log (the engine's status, reason, code and message), never the
            // credentials, headers or app keys the request carried.
            Log::warning('UTD-STREAM token not minted', [
                'user_id' => (int) $user->id,
                'room' => (string) $request->room_name,
                'status' => $outcome['status'] ?? null,
                'reason' => $outcome['reason'] ?? null,
                'code' => is_array($result) && is_scalar($result['code'] ?? null) ? (string) $result['code'] : null,
                'message' => is_array($result) && is_scalar($result['message'] ?? null) ? mb_substr((string) $result['message'], 0, 200) : null,
            ]);

            return Common::apiResponse(false, 'Failed to generate token', null, 500);
        }

        // A writing ban follows the person into the room: the room's chat-ban list is written now that
        // the engine has the room, with him in it. The kit drops chat from whoever the list names.
        // Best effort here (logged): the ban itself and the sweep do not depend on it.
        if ($room && ($writeKey = \App\Support\BanRestrictions::roleKey('blocks_chat_write')) !== null && $banGuard->restriction($user, $writeKey)) {
            try {
                (new \Modules\VoiceRooms\Services\RoomBanEnforcement(app(\App\Domain\Services\BanEnforcer::class)))->syncChatBans($room, (int) $user->id);
            } catch (\Throwable $e) {
                \Log::warning('chat ban list not written at join', ['user_id' => $user->id, 'room_id' => $room->id, 'error' => $e->getMessage()]);
            }
        }

        return Common::apiResponse(true, 'Success', $result);
    }

    /**
     * The layout the room was saved with, on EVERY mint of an audio room. The app sends the seat count and mode id only for the host, so a
     * person who came in second sent none, and the engine - which sets the seat grid up from a mint when the room has none (it was closed
     * when it emptied) - opened it empty. The host's own values win; a mode that is not an open seat layout gives the room's
     * default layout, as the downgrade above does, and only the host's own values are taken from the client. The seat count is the layout's, the number the host's own kit asks for.
     *
     * @param  array<string,mixed>  $extra
     * @return array<string,mixed>
     */
    private function withSavedLayout(array $extra, \Modules\VoiceRooms\Entities\Room $room): array
    {
        if (isset($extra['mode_id']) && $extra['mode_id'] !== '' && isset($extra['seat_count']) && $extra['seat_count'] !== '') {
            return $extra;
        }

        // A mode that is not an open seat layout or the cinema (none saved, an add-on that is not installed, a mode the admin switched off) gives
        // the default layout: a room must come up with seats. The cinema is kept: the engine has a layout of its own for it, and a guest who is first
        // into an emptied cinema room must not open it as the default one.
        $mode = (string) $room->mode;
        if (!in_array($mode, \Modules\VoiceRooms\Services\RoomModeService::savedModeIds(), true)
            || \Modules\VoiceRooms\Services\RoomModeService::isBlocked($mode)) {
            $mode = \Modules\VoiceRooms\Services\RoomModeService::defaultMode();
        }

        if (!isset($extra['mode_id']) || $extra['mode_id'] === '') {
            $extra['mode_id'] = $mode;
        }
        if (!isset($extra['seat_count']) || $extra['seat_count'] === '') {
            $seats = \Modules\VoiceRooms\Services\RoomModeService::seats($mode);
            if ($seats) {
                $extra['seat_count'] = $seats;
            }
        }

        return $extra;
    }
}
