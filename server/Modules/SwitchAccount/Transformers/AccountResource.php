<?php

namespace Modules\SwitchAccount\Transformers;

use App\Models\User;
use App\Support\UserExtensions;
use Modules\SwitchAccount\Entities\UserAccount;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountResource extends JsonResource
{
    public function toArray($request)
    {
        $authId      = auth()->id();
        $accountId   = $this->id;

        $userAccount = UserAccount::where(function ($q) use ($authId, $accountId) {
            $q->where('parent_user_id',  $authId)
                ->where('child_user_id',   $accountId);
        })->orWhere(function ($q) use ($authId, $accountId) {
            $q->where('parent_user_id',  $accountId)
                ->where('child_user_id',   $authId);
        })
            ->first();

        $total_unread_message = \App\Support\FeatureCalls::call('chat.unread_count', 0, (int) $this->id);
        return [
            'id'            =>  $this->id,
            'image'         =>  \App\Support\Avatar::of($this),
            'name'          =>  $this->name,
            'uid'          => $this->uid,
            'user_type'     => $this->type_user,
            'sender_level'  => $this->total_sender_level ?? 0,
            'received_level'  => $this->total_received_level ?? 0,
            'unread_messages'  => $total_unread_message ?? 0,
            'key'           =>  $userAccount?->key,
            'expire'        =>  $userAccount?->expire,
            'can_switch'    => ($this->id == $authId ? false : true),
            'vip' => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', @$this),
            ...\App\Support\UserIdFields::fields($this),
            'level' => self::levelImages($this->resource),
            'user_types' => $this->user_types,
            'country' => self::country($this->resource),
        ];
    }

    /** the level badges; a base without the levels feature has none to show (the method is theirs, so ask UserExtensions first) */
    public static function levelImages(User $user): array
    {
        $has = UserExtensions::hasMethod('getImageReceiverOrSender');

        return [
            'receiver_img' => $has ? ($user->getImageReceiverOrSender('receiver_id', 1)->img ?? '') : '',
            'sender_img' => $has ? ($user->getImageReceiverOrSender('sender_id', 2)->img ?? '') : '',
        ];
    }

    public static function country(User $user): ?array
    {
        $country = $user->country;

        return $country ? [
            'id' => $country->id,
            'name' => $country->name ?? '',
            'flag' => $country->flag ?? '',
            'language' => $country->language ?? '',
            'e_name' => $country->e_name ?? '',
            'phone_code' => $country->phone_code ?? '',
            'iso' => substr((string) $country->iso, 0, 2),
        ] : null;
    }
}
