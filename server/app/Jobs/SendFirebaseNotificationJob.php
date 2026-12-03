<?php
namespace App\Jobs;

use App\Models\User;
use App\Helpers\Common;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Utils;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

class SendFirebaseNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public array $tokens,
        public string $title,
        public ?string $body = null,   // media messages (image/audio/sticker) carry no text, so null is allowed
        public array $data = [],
        public ?string $messageType = null,
        public $user = null,
        public string $action = '',
        public string $type = '',
        public string $id = '',
        public string $notification_type = 'user_notification',
        public ?string $deliveryRef = null,
    ) {}

    public function handle()
    {
        $start = microtime(true);
        $url = Common::fcmSendUrl();
        if ($url === null) {
            \App\Events\PushDeliveryReported::dispatchFor($this->deliveryRef, 0, count($this->tokens));

            return;
        }
        $api_access_key = \App\Services\Notifications\FirebaseNotificationService::getPublicGoogleAccessToken();

        $client = new Client([
            'http_errors' => false,
            'headers'  => [
                'Authorization' => 'Bearer ' . $api_access_key,
                'Content-Type'  => 'application/json',
            ]
        ]);

        $promises = [];

        $users =  User::select(['id', 'notification_id'])->whereIn('notification_id',$this->tokens)
            ->where('is_logout', 0)
            ->where('notification_id', '!=', null)
            ->get();

        $userExtras = $this->user ? \App\Support\UserPayload::extras(null, 'notification_user', $this->user) : [];
        // the same for every device of this push: read once, not once per token
        $color = \App\Services\Notifications\FirebaseNotificationService::notificationColor();

        foreach ($users as $user) {

            $token = $user->notification_id;


            $notification = [
                'title' => $this->title,
                'body'  => $this->body ?? '',
            ];

            $userData = [];
            if ($this->user) {

                $userData = [
                    'user_id'        => $this->user->id,
                    'name'           => $this->user->name,
                    'uid'           => $this->user->uid,
                    ...$userExtras,
                    'image'          => \App\Support\Avatar::of($this->user) ?? '',
                ];
            }

            $dataPayload = [
                'click_action'       => 'FLUTTER_NOTIFICATION_CLICK',
                'message-type'       => (string) ($this->messageType ?? ''),
                'action'             => $this->action,
                'type'               => $this->type,
                'id'                 => $this->id,
                'notification_type'  => $this->notification_type,
            ];

            foreach ($this->data as $key => $value) {
                $dataPayload[$key] = is_array($value) ? json_encode($value) : (string) $value;
            }

            if (!empty($userData)) {
                $dataPayload['user'] = json_encode($userData); // user must be a string too
            }

            $payload = [
                'token'        => $token,
                'notification' => $notification,
                'data'         => $dataPayload,
            ];

            $payload = \App\Services\Notifications\FirebaseNotificationService::withImage($payload, $this->data);
            $payload = \App\Services\Notifications\FirebaseNotificationService::withColor($payload, $color);
            $payload = \App\Services\Notifications\FirebaseNotificationService::withTag($payload, $this->data);

            $promises[$token] = $client->postAsync($url, [
                'json' => ['message' => $payload]
            ]);
        }

        $outcome = \App\Support\FcmResponseLog::settle('SendFirebaseNotificationJob', $promises);
        \App\Support\FcmResponseLog::forgetGone($outcome['gone']);
        // a token with no signed-in user behind it was not sent either
        \App\Events\PushDeliveryReported::dispatchFor($this->deliveryRef, $outcome['sent'], count($this->tokens) - $outcome['sent']);
    }

}
