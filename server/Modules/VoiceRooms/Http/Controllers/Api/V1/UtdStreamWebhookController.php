<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use Modules\VoiceRooms\Services\MicDayTimer;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\VoiceRooms\Events\UtdStreamWebhookReceived;
use Modules\VoiceRooms\Entities\LiveTime;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Services\RoomHands;
use Modules\VoiceRooms\Domain\Services\RoomOccupancyReconciler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class UtdStreamWebhookController extends Controller
{
    /**
     * The engine events the listeners of UtdStreamWebhookReceived are told, by their name: the tracks (a listener's own video track), the participant that left, the room
     * that finished or the live that ended, and the PK battle events. Every other event is the voice room's alone.
     */
    private const TOLD_TO_LISTENERS = ['track_published', 'track_unpublished', 'participant_left', 'room_finished', 'live_ended', 'pk_started', 'pk_ended'];

    /**
     * Handle incoming webhooks from UTD-Stream
     */
    public function handle(Request $request)
    {
        $event = $request->input('event');
        $data = $request->all();

        Log::info('UTD-Stream webhook received', [
            'event' => $event,
            'data' => $data,
        ]);

        try {
            // The features that follow the engine's rooms and tracks listen to the events below by name: they are told first, with the body
            // as the engine sent it, before the voice room's own handler runs (a handler that returns early must not hide the event from them). The voice rooms
            // behave as they always did; the event is dispatched and nothing more is known here about who listens.
            if (in_array($event, self::TOLD_TO_LISTENERS, true)) {
                event(new UtdStreamWebhookReceived($event, $data));
            }

            match ($event) {
                // Room Events
                'room_started' => $this->handleRoomStarted($data),
                'room_finished' => $this->handleRoomFinished($data),
                'live_ended' => $this->handleRoomFinished($data),
                'participant_joined' => $this->handleParticipantJoined($data),
                'participant_left' => $this->handleParticipantLeft($data),
                'track_published' => $this->handleTrackPublished($data),
                'track_unpublished' => $this->handleTrackUnpublished($data),

                // Call Events
                'call_initiated' => $this->handleCallInitiated($data),
                'call_ringing' => $this->handleCallRinging($data),
                'call_accepted' => $this->handleCallAccepted($data),
                'call_rejected' => $this->handleCallRejected($data),
                'call_busy' => $this->handleCallBusy($data),
                'call_ended' => $this->handleCallEnded($data),
                'call_missed' => $this->handleCallMissed($data),

                // PK battle events belong to the live PK add-on: the base tells it (UtdStreamWebhookReceived, above) and
                // answers 200 whether or not anybody listens. The add-on keeps the pk_live switch (it records nothing
                // while it is closed, so no active battle is ever seen for gift scoring).
                'pk_started',
                'pk_ended',
                'pk_invited' => null,

                // Deferred, not unknown — reason 1 of 3: stage_* (six
                // events). Live-room "stage" invites already run end-to-end on
                // the UTD Stream package's own protocol (data-channel
                // `_speaker_invitation` + inviteToSpeak/acceptInvitation/
                // declineInvitation — see room_controller.dart in the app repo:
                // "the invite is to the STAGE, not a numbered mic seat"). The
                // backend has no stage concept at all, and no confirmed app
                // contract for one yet — do not invent one here.
                'stage_request',
                'stage_joined',
                'stage_left',
                'stage_invitation_sent',
                'stage_invitation_declined',
                'stage_invitation_accepted' => Log::debug('UTD-Stream webhook deferred: no backend stage contract yet', ['event' => $event, 'data' => $data]),

                // Deferred, not unknown — reason 2 of 3: seat_* (four
                // events). Different reason than stage_*: mic seats already have
                // a working owner at runtime — the kit manages them through its
                // own `_seat_update` protocol, which is what writes
                // room_microphones (see EnteranceRoomServices / MicService).
                // Writing seat state from this webhook too, without knowing
                // which side is authoritative, creates a second source of truth
                // for the same seat — the exact trap already hit twice (two
                // settings stores, two withdrawal systems). Do not write
                // room_microphones from here. (participant_left only lets go of the seat of a user the engine no longer has: freeTheSeatOf.)
                'seat_taken',
                'seat_left',
                'seat_locked',
                'seat_unlocked' => Log::debug('UTD-Stream webhook deferred: seat state is owned by the kit protocol', ['event' => $event, 'data' => $data]),

                // Deferred, not unknown — reason 3 of 3:
                // participant_role_changed changes a permission, and its payload
                // carries role.changed_by/role.reason — meaning the role
                // decision was already made somewhere else. Unclear whether this
                // event is a notification or a command, and unclear which side
                // is authoritative if our own admin/host action disagrees with
                // it. Do not act on it here.
                'participant_role_changed' => Log::debug('UTD-Stream webhook deferred: role source of truth unconfirmed', ['event' => $event, 'data' => $data]),

                // Log::warning is silently dropped in production: every client
                // runs LOG_LEVEL=error (see WatchDiskAndLogs), so a genuinely new
                // event type from the engine used to vanish here with a 200 and
                // no trace anywhere — which is exactly how 24 battles scored
                // 0-0 for months unnoticed. Log::error survives that threshold.
                default => Log::error('Unknown UTD-Stream webhook event', ['event' => $event, 'data' => $data]),
            };

            return response()->json(['status' => 'ok'], 200);
        } catch (\Exception $e) {
            Log::error('UTD-Stream webhook processing error', [
                'event' => $event,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['status' => 'error'], 500);
        }
    }

    /** The engine's track.type as its name (it forwards a numeric enum under the v1 schema); see UtdStreamWebhookReceived::trackType(). */
    private function trackType(array $data): ?string
    {
        return (new UtdStreamWebhookReceived('track', $data))->trackType();
    }

    // ─── Room Event Handlers ─────────────────────────────────

    private function handleRoomStarted($data)
    {
        // Intentionally a no-op: room_started fires when the engine room is created (the host is still connecting).
    }

    private function handleRoomFinished($data)
    {
        // Real-time mirror of the full-sync deactivation: when the UTD Stream room
        // ends, clear local occupancy and flip is_live off. Same reconciler used
        // by the rooms:sync-occupancy command — no duplicated logic.
        //
        // Also handles live_ended: identical payload shape
        // (room.name/room.sid/participant.identity/participant.reason per
        // utdsoftware.com/ar/developers/webhooks) and identical meaning — the
        // broadcast is over. Closes the "viewer stuck in a finished live" gap
        // server-side; the app-side immediate fix landed separately (a0d7ec792).
        $roomName = $data['room']['name'] ?? null;
        $room = app(RoomOccupancyReconciler::class)->resolveRoom($roomName);

        if (! $room) {
            return;
        }

        app(RoomOccupancyReconciler::class)->deactivateRoom($room);
    }

    private function handleParticipantJoined($data)
    {
        // Real-time mirror of the room_login path: add the participant (a
        // users.id, per UtdStreamController::token identity) to room_visitors.
        $roomName = $data['room']['name'] ?? null;
        $userId = (int) ($data['participant']['identity'] ?? 0);

        if ($userId <= 0) {
            return;
        }

        $room = app(RoomOccupancyReconciler::class)->resolveRoom($roomName);
        if (! $room) {
            return;
        }

        app(RoomOccupancyReconciler::class)->addParticipant($room, $userId);
        $this->rememberTheSession($room, $userId, $data);

        // A media token minted before a ban still opens the room: apply the ban the moment he arrives.
        try {
            $user = \App\Models\User::query()->find($userId);
            if ($user) {
                (new \Modules\VoiceRooms\Services\RoomBanEnforcement(app(\App\Domain\Services\BanEnforcer::class)))->onJoined($room, $user);
            }
        } catch (\Throwable $e) {
            \Log::warning('ban check on participant_joined failed', ['user_id' => $userId, 'room_id' => $room->id, 'error' => $e->getMessage()]);
        }
    }

    private function handleParticipantLeft($data)
    {
        // Real-time mirror of the room_logout path: remove the participant from
        // room_visitors and flip is_live off if the room is now empty.
        $roomName = $data['room']['name'] ?? null;
        $userId = (int) ($data['participant']['identity'] ?? 0);

        if ($userId <= 0) {
            return;
        }

        // Leaving the room always ends mic time — covers crash-exits where
        // track_unpublished may never arrive. No-op without an open timer.
        $this->closeLiveTimer($userId);

        $room = app(RoomOccupancyReconciler::class)->resolveRoom($roomName);
        if (! $room) {
            return;
        }

        app(RoomOccupancyReconciler::class)->removeParticipant($room, $userId);
        $this->freeTheSeatOf($room, $userId, $data);
    }

    /**
     * The engine says this user is no longer in the room, so the seat of the rooms' mirror (`room_microphones`) he still holds is let go, the way
     * the quit-room path lets it go. A user who leaves with the app (not by its exit) never calls the server, and a crash never does either: without
     * this the mirror kept him on a seat the engine no longer has. It follows the engine and never writes a seat the engine did not drop (the seat_*
     * events stay with the kit). The webhook owes the engine a 200: a failure is logged (error level: the clients log errors only), not thrown.
     *
     * There is no grace period and no second question to the engine before it lets go (the event is the engine's own word, and a network call inside the
     * webhook is what the probe's comment rules out). A user who comes back at once takes his seat again through the kit, whose answer is the one the
     * rooms read first (`KitRoomSeats`: the mirror is only the fallback when the kit does not answer): where the mirror and the kit differ, the kit decides.
     */
    private function freeTheSeatOf(Room $room, int $userId, array $data): void
    {
        if ($room->type !== 'audio') {
            return;
        }

        // A `participant_left` can arrive late, after the same user came back on a new connection: it belongs to the session that ended, not to the
        // one that runs now, so it lets go of nothing. The session the engine last told us about is kept at `participant_joined`; an event of
        // another session is ignored, one of the same session (or of a user whose join we never saw) frees the seat.
        $sid = $this->sessionOf($data);
        $current = Cache::get($this->sessionKey($room, $userId));
        if ($sid !== null && $current !== null && $current !== $sid) {
            return;
        }

        try {
            RoomHands::goMicrophoneHand2((int) $room->uid, $userId, (int) $room->id);
            Cache::forget($this->sessionKey($room, $userId));
        } catch (\Throwable $e) {
            Log::error('seat release on participant_left failed', ['user_id' => $userId, 'room_id' => $room->id, 'error' => $e->getMessage()]);
        }
    }

    private function rememberTheSession(Room $room, int $userId, array $data): void
    {
        $sid = $this->sessionOf($data);
        if ($sid !== null) {
            Cache::put($this->sessionKey($room, $userId), $sid, now()->addDay());
        }
    }

    private function sessionKey(Room $room, int $userId): string
    {
        return 'voice_rooms:engine_session:' . $room->id . ':' . $userId;
    }

    private function sessionOf(array $data): ?string
    {
        $sid = $data['participant']['sid'] ?? null;

        return is_string($sid) && $sid !== '' ? $sid : null;
    }

    /**
     * live_times writer for the UTD Stream room flow.
     *
     * The legacy writers (POST rooms/up-microphone | leave-microphone |
     * liveTime) died with the engine-room rollout — the new
     * client takes mic seats through the engine, so the host live-hours feed
     * (salaries) went silent. In the engine, publishing an audio track IS
     * being on a mic seat (audience can't publish), so these webhooks are the
     * authoritative successor: AUDIO track_published opens a timer (mirrors
     * MicService::upMic2), AUDIO track_unpublished / participant_left closes
     * it (same math as MicDayTimer::calcTime).
     */
    private function handleTrackPublished($data)
    {
        $trackType = $this->trackType($data);
        $userId = (int) ($data['participant']['identity'] ?? 0);

        if ($trackType !== 'AUDIO') {
            return;
        }

        if ($userId <= 0) {
            return;
        }

        // An open timer of any day is a session still running (or one whose close never came): it is closed by whoever closes it (hours written,
        // cut at midnight), never deleted here, and a second timer is not opened beside it.
        // check and create under the user's row lock: two publishes at the same instant open one timer, not two
        \Illuminate\Support\Facades\DB::transaction(function () use ($userId) {
            \Illuminate\Support\Facades\DB::table('users')->where('id', $userId)->lockForUpdate()->value('id');

            // a timer forgotten for more than the cap is not this session: it ends with zero first, so the new session opens its own timer
            \Modules\VoiceRooms\Services\MicSessions::endStaleTimersOf($userId);

            $hasOpenTimer = LiveTime::query()
                ->where('uid', $userId)
                ->whereNull('end_time')
                ->exists();

            if (! $hasOpenTimer) {
                LiveTime::query()->create([
                    'uid' => $userId,
                    'start_time' => now()->timestamp,
                ]);
            }
        });
    }

    private function handleTrackUnpublished($data)
    {
        $trackType = $this->trackType($data);
        $userId = (int) ($data['participant']['identity'] ?? 0);

        // The raw engine event leaves the type out when it is the enum's zero (AUDIO) on an unpublish, so a missing type is the audio track; a
        // named or numbered VIDEO/DATA track never closes a mic timer.
        if ($trackType !== 'AUDIO' && ! ($trackType === null && ! isset($data['track']['type']))) {
            return;
        }

        if ($userId > 0) {
            $this->closeLiveTimer($userId);
        }
    }

    private function closeLiveTimer(int $userId): void
    {
        // MicDayTimer::calcTime closes today's open timer, computes hours and
        // updates today_days — identical to the legacy leave-microphone path.
        // Guard the lookup: identities always come from issued tokens, but a
        // since-deleted user must not 500 the webhook (the relay would retry).
        if (! \App\Models\User::query()->whereKey($userId)->exists()) {
            return;
        }

        MicDayTimer::calcTime($userId);
    }

    // ─── Call Event Handlers ─────────────────────────────────

    private function handleCallInitiated($data)
    {
        // TODO: Send push notification to callee
        // Example:
        // $calleeId = $data['call']['callee_identity'] ?? null;
        // $callerId = $data['call']['caller_identity'] ?? null;
        // $callId = $data['call']['call_id'] ?? null;
        //
        // if ($calleeId) {
        //     sendPushNotification($calleeId, [
        //         'type' => 'incoming_call',
        //         'call_id' => $callId,
        //         'caller' => $callerId,
        //     ]);
        // }
    }

    private function handleCallRinging($data)
    {
        // TODO: Update call status, notify caller that callee device is ringing
    }

    private function handleCallAccepted($data)
    {
        // TODO: Update call status, notify both parties
    }

    private function handleCallRejected($data)
    {
        // TODO: Update call status, notify caller
    }

    private function handleCallBusy($data)
    {
        // TODO: Update call status, notify caller that callee is busy
    }

    private function handleCallEnded($data)
    {
        // TODO: Update call logs, calculate duration, notify parties
        // $duration = $data['call']['duration_seconds'] ?? 0;
        // $endReason = $data['call']['end_reason'] ?? 'unknown';
    }

    private function handleCallMissed($data)
    {
        // TODO: Create missed call notification
        // Example:
        // $calleeId = $data['call']['callee_identity'] ?? null;
        // $callerId = $data['call']['caller_identity'] ?? null;
        //
        // if ($calleeId) {
        //     createNotification($calleeId, [
        //         'type' => 'missed_call',
        //         'from' => $callerId,
        //     ]);
        // }
    }
}
