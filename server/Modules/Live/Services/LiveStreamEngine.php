<?php

namespace Modules\Live\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The live broadcast's own client of the UTD Stream engine, over the credentials the live feature keeps (`live.utd_stream.*`, see
 * LiveStreamSettings). The voice rooms have their own copy over their own keys, so each feature runs alone and the two can point at
 * different engine accounts; the circuit breaker keys are separate for the same reason.
 */
class LiveStreamEngine implements \Modules\VoiceRooms\Contracts\StreamEngine
{
    // Direct backend endpoint (bypasses the CDN/proxy layer that was dropping
    // ~0.75-2% of concurrent connections → cURL error 28 with 0 bytes).
    // Verified 2026-06-11: 2000 reqs x50 concurrent from the jo VM = 0 failures
    // vs 15 on the proxied apex domain.
    //
    // Resolution order (highest → lowest):
    //   1. runtime DB override  `live.utd_stream.base_url` setting
    //   2. config/env           `live.stream.base_url` (UTD_STREAM_BASE_URL)
    // The config default IS the production url, so prod is unchanged; a clone
    // (test / Meow Live) points elsewhere via env without touching code.

    private const STREAM_CB_FAILURES_KEY = 'live_utd_stream_cb_failures';
    private const STREAM_CB_OPEN_KEY = 'live_utd_stream_cb_open';
    private const STREAM_CB_WAS_OPEN_KEY = 'live_utd_stream_cb_was_open';
    private const STREAM_CB_THRESHOLD = 5;
    private const STREAM_CB_OPEN_SECONDS = 60;

    /** Measurement calls never hold a worker for the full shared timeout. */
    private const PROBE_TIMEOUT_SECONDS = 5;

    /** the broadcast's own engine keys are set (app id and server secret); never answered from the rooms' keys */
    public function isConfigured(): bool
    {
        return (string) LiveStreamSettings::get('app_id') !== '' && (string) LiveStreamSettings::get('server_secret') !== '';
    }

    private function streamBaseUrl()
    {
        return LiveStreamSettings::get('base_url')
            ?: config('live.stream.base_url', 'https://engine.udt-stream.com/api/v1');
    }

    public function streamData($key = null)
    {
        $data = [
            'app_id' => LiveStreamSettings::get('app_id') ?? '',
            'server_secret' => LiveStreamSettings::get('server_secret') ?? '',
        ];

        if ($key) {
            return $data[$key] ?? null;
        }

        return $data;
    }

    /**
     * @param  array|null  $outcome  OUT. Delivery verdict for callers that must know
     *   whether the call actually reached the engine: ['delivered' => bool,
     *   'reason' => 'ok'|'circuit_open'|'transport'|'http_error'|'exception',
     *   'status' => int|null]. Needed because this method returns null for FOUR
     *   different things — breaker open, transport failure, thrown exception, and a
     *   2xx whose body is empty/not JSON — so the return value alone cannot tell a
     *   dropped frame from a delivered one. Optional and trailing: the ~30 existing
     *   call sites are unchanged and simply ignore it.
     */
    private function streamRequest($method, $path, $data = [], int $retryTimes = 0, ?int $timeoutSeconds = null, ?array &$outcome = null, array $extraHeaders = [])
    {
        $outcome = ['delivered' => false, 'reason' => 'exception', 'status' => null];

        $appId = $this->streamData('app_id');
        $secret = $this->streamData('server_secret');

        $headers = array_merge([
            'X-App-Id' => $appId,
            'X-App-Secret' => $secret,
        ], $extraHeaders);

        // No fallback to anybody else's credentials: a broadcast whose own engine keys are empty says so, loudly, and sends nothing.
        if (! $this->isConfigured()) {
            Log::error('Live UTD-STREAM engine is not configured (live.utd_stream.app_id / server_secret are empty)', ['path' => $path]);
            $outcome = ['delivered' => false, 'reason' => 'not_configured', 'status' => null];

            return null;
        }

        if (Cache::get(self::STREAM_CB_OPEN_KEY)) {
            // The breaker is the widest silent-drop window in this class: for its
            // full open period EVERY frame is discarded here and reported as null.
            $outcome = ['delivered' => false, 'reason' => 'circuit_open', 'status' => null];

            return null;
        }

        $url = $this->streamBaseUrl() . $path;
        $timeout = $timeoutSeconds ?? (int) config('live.stream.timeout_seconds', 10);

        try {
            $request = Http::withHeaders($headers)->acceptJson()->timeout($timeout);

            if ($retryTimes > 0) {
                // Retry transport-level failures only (never HTTP error responses),
                // with a short fixed backoff. throw=false keeps the non-2xx behaviour
                // identical to the non-retry path (response is returned, not thrown).
                $request = $request->retry(
                    $retryTimes + 1,
                    (int) config('live.stream.retry_backoff_ms', 150),
                    function ($exception) {
                        if (! $exception instanceof ConnectionException) {
                            return false;
                        }

                        // Count every failed attempt — not just the final failure —
                        // so the breaker opens fast under a full outage. (The final
                        // attempt is counted by the catch below; this callback is
                        // only invoked for attempts that will be retried.)
                        $this->recordStreamFailure();

                        return true;
                    },
                    false
                );
            }

            $response = match (strtoupper($method)) {
                'GET' => $request->get($url, $data),
                'POST' => $request->post($url, $data),
                'PUT' => $request->put($url, $data),
                'DELETE' => $request->delete($url, $data),
                default => $request->post($url, $data),
            };

            Cache::forget(self::STREAM_CB_FAILURES_KEY);

            if (Cache::pull(self::STREAM_CB_WAS_OPEN_KEY)) {
                Log::info('UTD-STREAM circuit breaker closed', ['path' => $path]);
            }

            // successful(), not json(): a 2xx with an empty or non-JSON body decodes
            // to null, and a 4xx/5xx body decodes to an array — the return value has
            // the delivery verdict exactly backwards in both cases.
            $outcome = [
                'delivered' => $response->successful(),
                'reason' => $response->successful() ? 'ok' : 'http_error',
                'status' => $response->status(),
            ];

            return $response->json();
        } catch (ConnectionException $e) {
            $this->recordStreamFailure();

            $outcome = ['delivered' => false, 'reason' => 'transport', 'status' => null];

            Log::error('UTD-STREAM API error', [
                'method' => $method,
                'path' => $path,
                'error' => $e->getMessage(),
            ]);
        } catch (\Exception $e) {
            Log::error('UTD-STREAM API error', [
                'method' => $method,
                'path' => $path,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    private function recordStreamFailure()
    {
        $failures = (int) Cache::get(self::STREAM_CB_FAILURES_KEY, 0) + 1;

        if ($failures >= self::STREAM_CB_THRESHOLD) {
            Cache::put(self::STREAM_CB_OPEN_KEY, true, self::STREAM_CB_OPEN_SECONDS);
            Cache::put(self::STREAM_CB_WAS_OPEN_KEY, true, self::STREAM_CB_OPEN_SECONDS * 5);
            Cache::forget(self::STREAM_CB_FAILURES_KEY);

            Log::warning('UTD-STREAM circuit breaker OPENED', [
                'failures' => $failures,
                'open_seconds' => self::STREAM_CB_OPEN_SECONDS,
            ]);

            return;
        }

        Cache::put(self::STREAM_CB_FAILURES_KEY, $failures, self::STREAM_CB_OPEN_SECONDS);
    }

    // ─── Token ───────────────────────────────────────────────

    /**
     * @param  array|null  $outcome  OUT — see streamRequest(). Needed because the
     *   engine's refusals on this path arrive as a non-empty JSON body, so the
     *   return value alone cannot tell a minted token from a 403. Optional and
     *   trailing: existing call sites are unchanged.
     */
    public function generateStreamToken($identity, $roomName, $name = null, $role = null, $service = null, array $extra = [], ?array &$outcome = null)
    {
        $body = [
            'identity' => $identity,
            'room_name' => $roomName,
        ];

        if ($name) $body['name'] = $name;
        if ($role) $body['role'] = $role;
        if ($service) $body['service'] = $service;

        // Optional engine hints (server-signed client flow): room_owner_id +
        // host-only seat layout params (seat_count/seat_mode/host_seat/mode_id)
        // + device context (os/device_model/os_version/app_version) — `os` is
        // required by the engine to grant the videoEffects (beauty filters)
        // entitlement; it fails closed without it.
        foreach ($extra as $key => $value) {
            if ($value !== null && $value !== '') {
                $body[$key] = $value;
            }
        }

        return $this->streamRequest('POST', '/token', $body, 0, null, $outcome);
    }

    /**
     * Merge identity attributes into the user wherever he is connected in the broadcast's own engine project (a "" value deletes that key).
     *
     * @param  array<string,string>  $attributes
     * @param  array|null  $outcome  OUT, see streamRequest().
     */
    public function putUserAttributes(string $identity, array $attributes, ?array &$outcome = null)
    {
        return $this->streamRequest('PUT', '/users/' . urlencode($identity) . '/attributes', ['attributes' => $attributes], 0, null, $outcome);
    }

    // ─── Rooms ───────────────────────────────────────────────

    public function listRooms()
    {
        // The engine paginates GET /rooms (default 20 per page, max 100,
        // newest first). A single unpaged call therefore returned only the 20
        // NEWEST active rooms — the occupancy sync treated every older
        // occupied room as stale and deactivated it (occupied rooms vanished
        // from the home list and their visitor counts zeroed, 2026-06-11).
        // Walk every page and hand callers the FULL flat list.
        $all = [];
        $page = 1;
        $totalPages = 1;

        do {
            // Params MUST go through $data: streamRequest passes $data as the
            // HTTP client's query option, and Guzzle's `query` REPLACES any
            // query string already in the URL — an inline ?per_page=&page=
            // was silently stripped (page 1 fetched twice, oldest rooms never
            // seen, room 311 wrongly deactivated — 2026-06-11).
            $resp = $this->streamRequest('GET', '/rooms', [
                'per_page' => 100,
                'page' => $page,
            ]);
            if (!is_array($resp)) {
                // Transport failure mid-walk: surface null on the FIRST page
                // (callers must not treat it as "no rooms"), or stop with what
                // we have on later pages rather than dropping earlier rooms.
                return $page === 1 ? $resp : $all;
            }

            $data = $resp['data'] ?? $resp;
            if (!is_array($data)) {
                return $page === 1 ? $resp : $all;
            }
            $all = array_merge($all, array_values(array_filter($data, 'is_array')));

            $pagination = $resp['pagination'] ?? null;
            $totalPages = is_array($pagination)
                ? max(1, (int) ($pagination['total_pages'] ?? 1))
                : 1;
            $page++;
        } while ($page <= $totalPages && $page <= 50);

        return $all;
    }

    public function getRoomInfo($roomName)
    {
        return $this->streamRequest('GET', '/rooms/' . urlencode($roomName));
    }

    /**
     * Current seat state: { seat_count, seat_mode, mode_id, rev, requests,
     * seats: [{ seat_index, occupant_identity, locked, reserved_for }] }.
     *
     * READ-ONLY, and used only by the seat-mirror probe for now. A short
     * timeout on purpose: nothing that calls this may hold a worker waiting on
     * it, because the answer is a measurement, never something a user is
     * blocked on.
     */
    public function getRoomSeats($roomName, ?array &$outcome = null)
    {
        return $this->streamRequest(
            'GET',
            '/rooms/' . urlencode($roomName) . '/seats',
            [],
            0,
            self::PROBE_TIMEOUT_SECONDS,
            $outcome
        );
    }

    /**
     * Who is currently on the stage: { members: [{ identity, name, role }] }.
     *
     * The stage is DERIVED on the engine side — there is no stage table there
     * and we must not build one here.
     */
    public function getRoomStage($roomName, ?array &$outcome = null)
    {
        return $this->streamRequest(
            'GET',
            '/rooms/' . urlencode($roomName) . '/stage',
            [],
            0,
            self::PROBE_TIMEOUT_SECONDS,
            $outcome
        );
    }

    /** @param  array|null  $outcome  OUT, see streamRequest(). */
    public function closeRoom($roomName, ?array &$outcome = null)
    {
        return $this->streamRequest('DELETE', '/rooms/' . urlencode($roomName), [], 0, null, $outcome);
    }

    public function updateRoomMetadata($roomName, $metadata)
    {
        return $this->streamRequest('PUT', '/rooms/' . urlencode($roomName) . '/metadata', [
            'metadata' => $metadata,
        ]);
    }

    // ─── Send Data ───────────────────────────────────────────
    // streamSendData is the low-level engine call; the sendToStream*
    // shims (RoomDataTrait) queue into it via PushStreamDataJob. The name must
    // stay distinct from the shim: Common composes both traits, and an
    // identical method name would be a trait collision.

    /**
     * @param  array|null  $outcome  OUT — see streamRequest(). SendRoomDataJob reads
     *   it to tell a delivered frame from a silently dropped one; every other caller
     *   omits it and behaves exactly as before.
     */
    public function streamSendData($roomName, $data, $destinationIdentities = null, ?array &$outcome = null)
    {
        $body = ['data' => $data];

        if ($destinationIdentities) {
            $body['destination_identities'] = (array)$destinationIdentities;
        }

        return $this->streamRequest(
            'POST',
            '/rooms/' . urlencode($roomName) . '/send-data',
            $body,
            (int) config('live.stream.send_data_retries', 1),
            (int) config('live.stream.send_data_timeout_seconds', 6),
            $outcome
        );
    }


    // ─── Participants ────────────────────────────────────────

    public function getParticipant($roomName, $identity)
    {
        return $this->streamRequest('GET', '/rooms/' . urlencode($roomName) . '/participants/' . urlencode($identity));
    }

    /** @param  array|null  $outcome  OUT — see streamRequest(). */
    public function kickUser($roomName, $identity, ?array &$outcome = null)
    {
        return $this->streamRequest('DELETE', '/rooms/' . urlencode($roomName) . '/participants/' . urlencode($identity), [], 0, null, $outcome);
    }

    public function muteUser($roomName, $identity, $audio = true, $video = false)
    {
        return $this->streamRequest('PUT', '/rooms/' . urlencode($roomName) . '/participants/' . urlencode($identity) . '/mute', [
            'audio' => $audio,
            'video' => $video,
        ]);
    }

    public function updatePermissions($roomName, $identity, $permissions)
    {
        return $this->streamRequest('PUT', '/rooms/' . urlencode($roomName) . '/participants/' . urlencode($identity) . '/permissions', $permissions);
    }

    public function updateParticipantMetadata($roomName, $identity, $metadata)
    {
        return $this->streamRequest('PUT', '/rooms/' . urlencode($roomName) . '/participants/' . urlencode($identity) . '/metadata', [
            'metadata' => $metadata,
        ]);
    }

    /** @param  array|null  $outcome  OUT, see streamRequest(). */
    public function forbidStream($roomName, $identity, ?array &$outcome = null)
    {
        return $this->streamRequest('PUT', '/rooms/' . urlencode($roomName) . '/participants/' . urlencode($identity) . '/forbid-stream', [], 0, null, $outcome);
    }

    public function resumeStream($roomName, $identity)
    {
        return $this->streamRequest('PUT', '/rooms/' . urlencode($roomName) . '/participants/' . urlencode($identity) . '/resume-stream');
    }

    // ─── Calls ───────────────────────────────────────────────

    public function initiateCall($callerIdentity, $calleeIdentity, $type = 'voice', $metadata = null)
    {
        $body = [
            'caller_identity' => $callerIdentity,
            'callee_identity' => $calleeIdentity,
            'type' => $type,
        ];

        if ($metadata) $body['metadata'] = $metadata;

        return $this->streamRequest('POST', '/calls', $body);
    }

    public function callRinging($callId, $identity)
    {
        return $this->streamRequest('POST', '/calls/' . urlencode($callId) . '/ringing', [
            'identity' => $identity,
        ]);
    }

    public function acceptCall($callId, $identity)
    {
        return $this->streamRequest('POST', '/calls/' . urlencode($callId) . '/accept', [
            'identity' => $identity,
        ]);
    }

    public function rejectCall($callId, $identity)
    {
        return $this->streamRequest('POST', '/calls/' . urlencode($callId) . '/reject', [
            'identity' => $identity,
        ]);
    }

    public function callBusy($callId, $identity)
    {
        return $this->streamRequest('POST', '/calls/' . urlencode($callId) . '/busy', [
            'identity' => $identity,
        ]);
    }

    public function endCall($callId, $identity)
    {
        return $this->streamRequest('POST', '/calls/' . urlencode($callId) . '/end', [
            'identity' => $identity,
        ]);
    }

    public function getCall($callId)
    {
        return $this->streamRequest('GET', '/calls/' . urlencode($callId));
    }

    public function listCalls($filters = [])
    {
        return $this->streamRequest('GET', '/calls', $filters);
    }

    // ─── Bans ────────────────────────────────────────────────

    /**
     * Replace the room's `_chat_bans` (identity => ISO end | null), the list of people the kits
     * drop chat from. Server-secret only: a participant, even a room admin, cannot write it.
     *
     * @param  array<string, string|null>  $banned
     * @param  array|null  $outcome  OUT, see streamRequest().
     */
    public function setChatBans($roomName, array $banned, ?array &$outcome = null)
    {
        return $this->streamRequest('PUT', '/rooms/' . urlencode($roomName) . '/chat-bans', [
            'banned' => $banned === [] ? new \stdClass() : $banned,
        ], 0, null, $outcome);
    }

    /** @param  array|null  $outcome  OUT, see streamRequest(). */
    public function banUser($identity, $roomName = null, $reason = null, $duration = null, ?array &$outcome = null)
    {
        $body = ['identity' => $identity];

        if ($roomName) $body['room_name'] = $roomName;
        if ($reason) $body['reason'] = $reason;
        if ($duration) $body['duration'] = $duration;

        return $this->streamRequest('POST', '/rooms/ban', $body, 0, null, $outcome);
    }

    /** @param  array|null  $outcome  OUT, see streamRequest(). */
    public function unbanUser($identity, $roomName = null, ?array &$outcome = null)
    {
        $body = ['identity' => $identity];

        if ($roomName) $body['room_name'] = $roomName;

        return $this->streamRequest('DELETE', '/rooms/ban', $body, 0, null, $outcome);
    }

    public function listBans()
    {
        return $this->streamRequest('GET', '/rooms/bans');
    }

    // ─── PK Battles ──────────────────────────────────────────

    /**
     * Report one scoring event to an in-progress PK battle.
     *
     * Idempotency-Key is the caller's job — it MUST be derived from the gift
     * event that earned the point (never random), so a queue retry reports
     * the exact same key and the engine's own dedup keeps the point from
     * being counted twice. Per the engine contract: an identical key with an
     * identical body is a no-op ("duplicate"); an identical key with a
     * different side/points is a 409 (`idempotency_key_reused`) — that is a
     * bug on our side, not a delivery failure, and callers must log it as
     * such rather than swallow it.
     *
     * @param  array|null  $outcome  OUT — see streamRequest(). status 409 with
     *   reason 'http_error' is the idempotency_key_reused case above.
     */
    public function sendPkScore(string $battleId, string $side, int $points, string $idempotencyKey, array $extra = [], ?array &$outcome = null)
    {
        $body = ['side' => $side, 'points' => $points];

        foreach (['user_id', 'user_name', 'user_avatar'] as $key) {
            if (($extra[$key] ?? null) !== null && $extra[$key] !== '') {
                $body[$key] = $extra[$key];
            }
        }

        return $this->streamRequest(
            'POST',
            '/pk/' . urlencode($battleId) . '/score',
            $body,
            0,
            null,
            $outcome,
            ['Idempotency-Key' => $idempotencyKey]
        );
    }

    /**
     * Recovery path for a missed pk_started/pk_ended webhook: the currently
     * running battle (if any) on this room, straight from the engine.
     */
    public function getPkRoomBattle(string $roomName, ?array &$outcome = null)
    {
        return $this->streamRequest('GET', '/pk/room/' . urlencode($roomName), [], 0, null, $outcome);
    }

    // ─── Project Info ────────────────────────────────────────

    public function getProjectInfo()
    {
        return $this->streamRequest('GET', '/project');
    }
}
