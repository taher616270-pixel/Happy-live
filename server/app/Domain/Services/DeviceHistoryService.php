<?php

namespace App\Domain\Services;

use App\Models\UserDevicesHistory;

/** the devices an account has signed in from (user_devices_histories): written by every sign-in, read by the device checks */
class DeviceHistoryService
{
    /** $deviceModel and $osVersion are what the app says about the phone; an old app says nothing and the stored values stay as they were */
    public function saveDeviceUser(int $userId, $deviceToken, ?string $deviceModel = null, ?string $osVersion = null)
    {
        if ($deviceToken != null) {
            $known = array_filter(['device_model' => $deviceModel, 'os_version' => $osVersion], fn ($v) => $v !== null);
            $userDevice = UserDevicesHistory::where('user_id', $userId)->where('device_token', $deviceToken)->first();
            if (!$userDevice) {
                UserDevicesHistory::create(
                    [
                        'user_id' => $userId,
                        'device_token' => $deviceToken,
                    ] + $known,
                );
            } else {
                // the same device again: the one row is updated (what the phone says now, and the time it was last used), never a second row
                $userDevice->fill($known);
                $userDevice->updated_at = now();
                $userDevice->save();
            }
        }
    }
}
