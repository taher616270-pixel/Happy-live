<?php

declare(strict_types=1);

namespace Modules\Live\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Live\Models\LiveStream;
use Modules\Live\Models\LiveStreamAdmin;
use Modules\Live\Services\LiveStreamEngine;
use Modules\Live\Support\StreamBanEnforcement;
use Modules\Live\Support\StreamBanLedger;
use Modules\RoomData\Support\RoomData;

/**
 * What the host (and the admins of his stream) do to a person in the broadcast. Two different actions:
 *  - kick: out at once and not back in for `minutes` (the engine bans him from this stream for that many seconds);
 *  - ban: out at once and never back in until somebody lifts it (the same ban without a duration; `DELETE .../bans/{user_id}` lifts it).
 * The engine does the keeping out (a new token for that stream is refused); "remove participant" is no kick, he would walk back in.
 * VIP protection: privilege 9 protects from a kick, 15 (and 9) from a ban, asked as the rooms ask it (`vip.privilege_has`).
 */
class StreamModerationController extends Controller
{
    private const KICK_PROTECTION = 9;

    private const BAN_PROTECTION = 15;

    /** the longest kick, as the rooms (RoomExpulsion::MAX_KICK_MINUTES): a longer one is cut to it, never turned into a ban */
    public const MAX_KICK_MINUTES = 1440;

    public function kick(Request $request, int $streamId)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'type' => ['nullable', 'in:kick,ban'],
            'minutes' => ['nullable', 'integer', 'min:1'],
        ]);
        $minutes = min((int) ($data['minutes'] ?? 5), self::MAX_KICK_MINUTES);
        $type = ($data['type'] ?? 'kick') === 'ban' ? 'ban' : 'kick';
        $targetId = (int) $data['user_id'];

        $stream = LiveStream::query()->find($streamId);
        if ($stream === null) {
            return Common::apiResponse(false, __('Stream not found.'), null, 404);
        }
        if (! $this->mayModerate($stream, (int) $request->user()->id, $type === 'ban' ? 'ban_users' : 'kick_from_room')) {
            return Common::apiResponse(false, __('you do not have permission'), null, 403);
        }
        if ($targetId === (int) $stream->owner_id || $targetId === (int) $request->user()->id || ! User::query()->whereKey($targetId)->exists()) {
            return Common::apiResponse(false, __('cant kick this user'), null, 422);
        }
        $protected = $type === 'ban'
            ? $this->holds($targetId, self::BAN_PROTECTION) || $this->holds($targetId, self::KICK_PROTECTION)
            : $this->holds($targetId, self::KICK_PROTECTION);
        if ($protected) {
            return Common::apiResponse(false, __('cant kick this user'), null, 422);
        }
        if (! app(LiveStreamEngine::class)->isConfigured()) {
            return Common::apiResponse(false, __('The live engine is not configured yet. Set its credentials in the admin settings before going live.'), null, 503);
        }

        try {
            (new StreamBanEnforcement())->evict($streamId, User::query()->findOrFail($targetId), $type === 'ban' ? null : Carbon::now()->addMinutes($minutes));
        } catch (\Throwable $e) {
            report($e);

            return Common::apiResponse(false, 'fail', null, 502);
        }

        // the person's own app shows why he is out (the same command the rooms send)
        RoomData::sendToStream_4('SendCustomCommand', $streamId, (int) $stream->owner_id, $targetId, json_encode([
            'messageContent' => ['message' => 'kickout', 'type' => $type, 'user_id' => $targetId, 'duration' => $type === 'ban' ? 0 : $minutes],
        ]));

        return Common::apiResponse(true, 'success');
    }

    public function unban(Request $request, int $streamId, int $userId)
    {
        $stream = LiveStream::query()->find($streamId);
        if ($stream === null) {
            return Common::apiResponse(false, __('Stream not found.'), null, 404);
        }
        if (! $this->mayModerate($stream, (int) $request->user()->id, 'ban_users')) {
            return Common::apiResponse(false, __('you do not have permission'), null, 403);
        }
        $engine = app(LiveStreamEngine::class);
        if (! $engine->isConfigured()) {
            return Common::apiResponse(false, __('The live engine is not configured yet. Set its credentials in the admin settings before going live.'), null, 503);
        }
        // what the host did is lifted, and a ban the panel or an account ban still holds on this stream stays: then the engine is sent THAT ban in its place (it keeps one ban
        // for the pair and replaces it), never a lift followed by a ban, so there is no moment he is free; with nothing else holding him the engine lifts the pair
        try {
            $delivered = StreamBanLedger::exclusive($streamId, $userId, function () use ($engine, $streamId, $userId): bool {
                $outcome = null;
                if (! StreamBanLedger::reapply($engine, $streamId, $userId, $outcome, StreamBanLedger::HOST)) {
                    $engine->unbanUser((string) $userId, (string) $streamId, $outcome);
                }
                if (! ($outcome['delivered'] ?? false)) {
                    return false;
                }
                StreamBanLedger::forget($streamId, $userId, StreamBanLedger::HOST);

                return true;
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            return Common::apiResponse(false, 'busy', null, 409);
        }
        if (! $delivered) {
            return Common::apiResponse(false, 'fail', null, 502);
        }

        return Common::apiResponse(true, 'success');
    }

    /** who is banned from this stream and until when (a kick runs out and leaves the list), for the host and an admin with the power to ban */
    public function bans(Request $request, int $streamId)
    {
        $stream = LiveStream::query()->find($streamId);
        if ($stream === null) {
            return Common::apiResponse(false, __('Stream not found.'), null, 404);
        }
        if (! $this->mayModerate($stream, (int) $request->user()->id, 'ban_users')) {
            return Common::apiResponse(false, __('you do not have permission'), null, 403);
        }

        return Common::apiResponse(true, 'success', StreamBanLedger::listForStream($streamId));
    }

    /** the owner always; an admin of the stream with the power (an admin with no list has every power) */
    private function mayModerate(LiveStream $stream, int $actorId, string $power): bool
    {
        if ($actorId === (int) $stream->owner_id) {
            return true;
        }
        $admin = LiveStreamAdmin::query()->where('stream_id', $stream->id)->where('user_id', $actorId)->first();

        return $admin !== null && ($admin->permissions === null || in_array($power, (array) $admin->permissions, true));
    }

    private function holds(int $userId, int $kind): bool
    {
        return (bool) FeatureCalls::call('vip.privilege_has', false, $userId, $kind);
    }
}
