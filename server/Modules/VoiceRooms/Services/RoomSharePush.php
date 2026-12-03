<?php

namespace Modules\VoiceRooms\Services;

use App\Helpers\Common;
use App\Jobs\SendFirebaseNotificationJob;
use App\Services\Notifications\FirebaseNotificationService;
use Illuminate\Support\Facades\Http;

/**
 * The push that shares a room (a room image on the notification and the room in its data), moved unchanged out of the base's
 * FirebaseNotificationService: the base's push carries no room. The group-key branch that never ran (`$isGroup` was always false) is gone.
 */
final class RoomSharePush
{
    /**
     * Send Firebase notification for room sharing with image support
     */
    public static function send($tokens, $title, $body, $roomImage = '', $roomId = null, $data = [], $messageType = 'share-room', $user = null)
    {
        try {
            if ($tokens == null) {
                return false;
            }

            $api_access_key = FirebaseNotificationService::getGoogleAccessToken();
            if (!$api_access_key) {
                return false;
            }

            $userData = [];

            if (gettype($tokens) == 'string') {
                $tokens = [$tokens];
            }

            $notification = [
                'title' => $title,
                'body' => $body,
            ];

            if (count($tokens) == 1) {
                $token = $tokens[0];
            } else {
                if ($tokens instanceof \Illuminate\Support\Collection) $tokens = $tokens->toArray();



                SendFirebaseNotificationJob::dispatch(
                    tokens: $tokens,
                    title: $title,
                    body: $body,
                    data: array_merge($data, [
                        'room_id' => $roomId,
                        'room_image' => $roomImage,
                        'image' => $roomImage
                    ]),
                    messageType: $messageType,
                    user: $user,
                )->onQueue('notification_heavy');

                return true;
            }

            if ($user) {
                $userData = [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'uid' => $user->uid,
                    // the colour-name pack is the mall's: without the mall nobody has one
                    'has_color_name' => (bool) \App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 18, true),
                    'image' => \App\Support\Avatar::of($user),
                ];
            }

            // Merge room data with existing data
            $mergedData = array_merge($data, [
                'room_id' => $roomId,
                'room_image' => $roomImage
            ]);

            $payload = [
                'token' => $token,
                'notification' => $notification,
                'data' => [
                    'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                    'message-type' => json_encode($messageType ?? ''),
                    'data' => json_encode($mergedData),
                ],
            ];

            if (isset($userData) && is_array($userData)) {
                $payload['data']['user'] = json_encode($userData);
            }

            // Add room image to notification
            if ($roomImage && !empty($roomImage)) {
                $payload['notification']['image'] = $roomImage;
            } else {
                $payload['notification']['image'] = Common::whiteLabel('notification_default_image', null, getAppLogo());
            }

            $headers = [
                'Authorization' => 'Bearer ' . $api_access_key,
                'Content-Type' => 'application/json',
            ];

            $url = FirebaseNotificationService::fcmSendUrl();
            if ($url === null) {
                return false;
            }

            $result = Http::withHeaders($headers)->post($url, [
                'message' => $payload
            ]);

            $resultDecoded = json_decode($result->body());

            \App\Support\FcmResponseLog::record('send_firebase_notification_with_room_image', $token, $result->status(), $result->body());

            return $resultDecoded;
        } catch (\Throwable $e) {
            \App\Support\FcmResponseLog::record('send_firebase_notification_with_room_image', $tokens[0] ?? null, null, null, is_array($tokens) ? count($tokens) : 1, $e->getMessage());
            return false;
        }
    }
}
