<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\NullPorts;

use Modules\VoiceRooms\Contracts\StreamEngine;

/** No voice rooms on this server, so no engine to talk to: every call answers null and says it was not delivered. */
final class NullStreamEngine implements StreamEngine
{
    public function streamData($key = null)
    {
        return null;
    }

    public function generateStreamToken($identity, $roomName, $name = null, $role = null, $service = null, array $extra = [], ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function listRooms()
    {
        return null;
    }

    public function getRoomInfo($roomName)
    {
        return null;
    }

    public function getRoomSeats($roomName, ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function getRoomStage($roomName, ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function closeRoom($roomName)
    {
        return null;
    }

    public function updateRoomMetadata($roomName, $metadata)
    {
        return null;
    }

    public function streamSendData($roomName, $data, $destinationIdentities = null, ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function getParticipant($roomName, $identity)
    {
        return null;
    }

    public function kickUser($roomName, $identity, ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function muteUser($roomName, $identity, $audio = true, $video = false)
    {
        return null;
    }

    public function updatePermissions($roomName, $identity, $permissions)
    {
        return null;
    }

    public function updateParticipantMetadata($roomName, $identity, $metadata)
    {
        return null;
    }

    public function forbidStream($roomName, $identity, ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function resumeStream($roomName, $identity)
    {
        return null;
    }

    public function initiateCall($callerIdentity, $calleeIdentity, $type = 'voice', $metadata = null)
    {
        return null;
    }

    public function callRinging($callId, $identity)
    {
        return null;
    }

    public function acceptCall($callId, $identity)
    {
        return null;
    }

    public function rejectCall($callId, $identity)
    {
        return null;
    }

    public function callBusy($callId, $identity)
    {
        return null;
    }

    public function endCall($callId, $identity)
    {
        return null;
    }

    public function getCall($callId)
    {
        return null;
    }

    public function listCalls($filters = [])
    {
        return null;
    }

    public function setChatBans($roomName, array $banned, ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function banUser($identity, $roomName = null, $reason = null, $duration = null, ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function unbanUser($identity, $roomName = null, ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function listBans()
    {
        return null;
    }

    public function sendPkScore(string $battleId, string $side, int $points, string $idempotencyKey, array $extra = [], ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function getPkRoomBattle(string $roomName, ?array &$outcome = null)
    {
        $outcome = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];
        return null;
    }

    public function getProjectInfo()
    {
        return null;
    }
}
