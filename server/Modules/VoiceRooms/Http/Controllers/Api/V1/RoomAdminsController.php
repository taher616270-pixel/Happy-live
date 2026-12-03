<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Helpers\Common;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Domain\Services\RoomReads;
use Modules\VoiceRooms\Domain\Services\RoomSettingsWriter;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Controllers\Api\V1\Concerns\RoomFailureMessage;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomAdminsResource;

/**
 * The room's admins and their powers.
 */
class RoomAdminsController extends Controller
{
    use RoomFailureMessage;

    protected $reads;
    protected $settings;

    public function __construct(
        RoomReads $reads,
        RoomSettingsWriter $settings,
    ) {
        $this->reads = $reads;
        $this->settings = $settings;
    }

    public function getAdmins(Request $request)
    {

        //if (!$request->owner_id && !$request->room_id) return Common::apiResponse(0, 'missing params', null, 422);
        try {
            $admins = $this->reads->roomAdmins($request->id);
        } catch (Exception $e) {
            $message = $this->roomFailureMessage($e, 'RoomController: request failed');
            return Common::apiResponse(0, $message, null, 422);
        }

        $data = RoomAdminsResource::collection($admins);
        return Common::apiResponse(1, '', $data, 200);
    }

    //make favorite room
    //cancel favorite room
    //Whether to set a password
    //Get other users in the room
    //set as admin
    public function is_admin(Request $request)
    {
        $uid      = $request->owner_id;
        $admin_id = $request->user_id;
        $roomId = $request->room_id;
        if ((!$uid || !$roomId) && !$admin_id) return Common::apiResponse(0, 'invalid data', null, 422);

        $room = $roomId
            ? Room::find($roomId)
            : Room::where('uid', $uid)->where('type', 'audio')->first();

        if (!$room) return Common::apiResponse(0, 'Room not exist', null, 422);
        $uid  = $room->uid;
        // Only the room owner may add an admin (matches remove_admin /
        // update_admin_permissions which already enforce this). Without this gate
        // ANY authenticated user could add an admin to ANY room.
        if ($request->user()->id != $room->uid) {
            return Common::apiResponse(0, 'you do not have permission', null, 403);
        }
        if ($room->uid == $admin_id) return Common::apiResponse(0, 'invalid data', null, 422);
        // Audio rooms keep the strict presence check (room_visitors is written
        // synchronously on entry). LIVE rooms' visitor rows are reconciled from
        // the UTD Stream webhooks (eventually consistent) — webhook lag must
        // not block persisting an admin the owner can SEE in the broadcast.
        if ($room->type === 'audio' && !$room->roomVisitors()->where('user_id', $admin_id)->exists()) {
            return Common::apiResponse(0, 'This user is not in this room', null, 404);
        }

        $adminRepo = app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class);
        $roomMax   = $room->total_admins;
        $configMaxRoom = Common::getConfig('max_room_admin') ?? 4;
        $maxAdmins = max($roomMax, $configMaxRoom);

        // Check if user is already an admin
        if ($adminRepo->isAdmin($room->id, $admin_id)) {
            return Common::apiResponse(0, 'This user is already an administrator, please do not repeat the settings', null, 444);
        }

        // Check if room is full
        if (!$adminRepo->canAddAdmin($room->id, $maxAdmins)) {
            return Common::apiResponse(0, 'room manager is full', null, 404);
        }

        // Add admin using repository (dual-write to both new table and legacy column).
        // Optional `permissions` array restricts the admin to those powers;
        // omitted/null = all powers (legacy behaviour).
        $permissions = is_array($request->permissions)
            ? array_values(array_filter($request->permissions, 'is_string'))
            : null;
        $res = $adminRepo->addAdmin($room->id, $admin_id, $request->user()->id ?? null, $permissions);

        if ($res) {
            // Get current admins for stream notification
            $adm_arr = $adminRepo->getAdmins($room->id)->toArray();

            $a = User::find($admin_id);
            $n = $a ? ($a->name ?: 'nan') : 'nan';

            // Send stream notification
            $ms = [
                'messageContent' => [
                    'message' => 'updateAdmins',
                    'admins' => array_values($adm_arr),
                    // carry per-admin permissions so clients enforce granular powers
                    // live (membership alone left restricted admins with ALL powers
                    // until a rejoin).
                    'admin_permissions' => $adminRepo->getAdminPermissions($room->id)
                ]
            ];

            RoomData::sendToStream('SendCustomCommand', $room->id, $uid, json_encode($ms));
            return Common::apiResponse(1, 'Set administrator successfully', $adm_arr, 200);
        } else {
            return Common::apiResponse(0, 'Failed to set administrator', null, 400);
        }
    }

    //cancel manager
    /**
     * Owner-only: edit an existing admin's permission set.
     * Body: room_id, user_id, permissions (array of keys) or null = all.
     */
    public function update_admin_permissions(Request $request)
    {
        $room = Room::find($request->room_id);
        if (!$room) return Common::apiResponse(0, 'Room not exist', null, 422);
        if ($room->uid != $request->user()->id) {
            return Common::apiResponse(0, __('you don not have permission'), null, 403);
        }

        $adminRepo = app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class);
        if (!$adminRepo->isAdmin($room->id, (int) $request->user_id)) {
            return Common::apiResponse(0, 'Not an administrator', null, 404);
        }

        $permissions = is_array($request->permissions)
            ? array_values(array_filter($request->permissions, 'is_string'))
            : null;
        $adminRepo->updatePermissions($room->id, (int) $request->user_id, $permissions);

        // Broadcast the updated admin+permissions so every client applies the new
        // power set live (previously this endpoint sent NOTHING — edits only took
        // effect after a full rejoin).
        $ms = [
            'messageContent' => [
                'message' => 'updateAdmins',
                'admins' => array_values($adminRepo->getAdmins($room->id)->toArray()),
                'admin_permissions' => $adminRepo->getAdminPermissions($room->id),
            ],
        ];
        RoomData::sendToStream('SendCustomCommand', $room->id, $room->uid, json_encode($ms));

        return Common::apiResponse(1, '', [
            'permissions' => $permissions,
        ]);
    }

    public function remove_admin(Request $request)
    {
        $user = $request->user();
        $uid      = $request->owner_id;
        $admin_id = $request->user_id;
        $roomId = $request->room_id;
        if ((!$uid && !$roomId) || !$admin_id) return Common::apiResponse(0, 'invalid data', null, 422);
        $room = $roomId
            ? Room::find($roomId)
            : Room::where('uid', $uid)->where('type', 'audio')->first();
        if (!$room) return Common::apiResponse(0, 'room not found', null, 422);
        $uid      = $room->uid;
        if ($user->id != $room->uid) return Common::apiResponse(0, __('you don not have permission'), null, 404);

        $adminRepo = app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class);

        // Check if user is an admin
        if (!$adminRepo->isAdmin($room->id, $admin_id)) {
            return Common::apiResponse(0, 'This user is not an administrator of this room', null, 404);
        }

        // Remove admin using repository (dual-write to both new table and legacy column)
        $res = $adminRepo->removeAdmin($room->id, $admin_id);

        if ($res) {
            // Get current admins for response
            $adm_arr = $adminRepo->getAdmins($room->id)->toArray();

            $a = User::find($admin_id);
            $n = $a ? ($a->name ?: 'nan') : 'nan';

            // Send stream notification
            $ms = [
                'messageContent' => [
                    'message' => 'updateAdmins',
                    'admins' => array_values($adm_arr),
                    // carry per-admin permissions so clients enforce granular powers
                    // live (membership alone left restricted admins with ALL powers
                    // until a rejoin).
                    'admin_permissions' => $adminRepo->getAdminPermissions($room->id)
                ]
            ];

            RoomData::sendToStream('SendCustomCommand', $room->id, $uid, json_encode($ms));
            return Common::apiResponse(1, 'Cancel administrator successfully', $adm_arr, 200);
        } else {
            return Common::apiResponse(0, 'Failed to cancel administrator', null, 400);
        }
    }

    public function adminOwner(Request $request)
    {
        $user = $request->user();
        if (!$request->type || !$request->room_id) return Common::apiResponse(0, 'missing param', null, 422);

        try {
            $check = $this->settings->adminOwner($request, $user);
        } catch (Exception $e) {
            $message = $this->roomFailureMessage($e, 'RoomController: request failed');
            return Common::apiResponse(0, $message, null, 422);
        }

        return Common::apiResponse(true, __('success process'), $check, 200);
    }
}
