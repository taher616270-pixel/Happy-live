<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * PORT (whoever talks to the real-time audio/video engine): every call the platform makes to the engine (token, room
 * state, kick / mute / ban, the data channel, calls, the PK score). A feature that talks to the engine binds its real client (over its own
 * settings) and may be handed to {@see \App\Support\StreamData} by class name; a server with none gets NullStreamEngine: every call answers
 * null and reports `delivered: false` through `$outcome`. The method list is the one every client of the engine implements, byte for byte
 * (a guard test holds it).
 *
 * Every method answers the engine's JSON body (an array) or null when the call did not reach it (breaker open, transport failure,
 * no engine). `$outcome` (OUT, optional) tells a delivered call from a dropped one: ['delivered' => bool, 'reason' => string, 'status' => ?int].
 */
interface StreamEngine
{
    public function streamData($key = null);

    public function generateStreamToken($identity, $roomName, $name = null, $role = null, $service = null, array $extra = [], ?array &$outcome = null);

    public function listRooms();

    public function getRoomInfo($roomName);

    public function getRoomSeats($roomName, ?array &$outcome = null);

    public function getRoomStage($roomName, ?array &$outcome = null);

    public function closeRoom($roomName);

    public function updateRoomMetadata($roomName, $metadata);

    public function streamSendData($roomName, $data, $destinationIdentities = null, ?array &$outcome = null);

    public function getParticipant($roomName, $identity);

    public function kickUser($roomName, $identity, ?array &$outcome = null);

    public function muteUser($roomName, $identity, $audio = true, $video = false);

    public function updatePermissions($roomName, $identity, $permissions);

    public function updateParticipantMetadata($roomName, $identity, $metadata);

    public function forbidStream($roomName, $identity, ?array &$outcome = null);

    public function resumeStream($roomName, $identity);

    public function initiateCall($callerIdentity, $calleeIdentity, $type = 'voice', $metadata = null);

    public function callRinging($callId, $identity);

    public function acceptCall($callId, $identity);

    public function rejectCall($callId, $identity);

    public function callBusy($callId, $identity);

    public function endCall($callId, $identity);

    public function getCall($callId);

    public function listCalls($filters = []);

    public function setChatBans($roomName, array $banned, ?array &$outcome = null);

    public function banUser($identity, $roomName = null, $reason = null, $duration = null, ?array &$outcome = null);

    public function unbanUser($identity, $roomName = null, ?array &$outcome = null);

    public function listBans();

    public function sendPkScore(string $battleId, string $side, int $points, string $idempotencyKey, array $extra = [], ?array &$outcome = null);

    public function getPkRoomBattle(string $roomName, ?array &$outcome = null);

    public function getProjectInfo();
}
