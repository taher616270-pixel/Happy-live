<?php

namespace Modules\Profile\Social\Http\Resources\Concerns;

use App\Support\UserPayload;

/**
 * What the two people lists (relations and visitors) show about a person besides the name: the worn frame, the VIP card and the two
 * level badges. The badges of the whole page are loaded once by the service and handed over with initializeData(); a resource built
 * without them asks the user model for its own. Each class that uses the trait keeps its own copy of the static state.
 */
trait ListsPeopleWithLevels
{
    public static $vipsReceivedImages = null;

    public static $vipsSenderImages = null;

    public static function initializeData($vipsReceivedImages, $vipsSenderImages): void
    {
        self::$vipsSenderImages = $vipsSenderImages;
        self::$vipsReceivedImages = $vipsReceivedImages;
    }

    public static function clear(): void
    {
        self::$vipsSenderImages = null;
        self::$vipsReceivedImages = null;
    }

    /** @return array{frame:mixed,frame_id:mixed,vip:array,level:array,color_name:string} */
    protected function look(): array
    {
        if (! self::$vipsReceivedImages && ! self::$vipsSenderImages) {
            // the level badges are what the Levels feature adds to a user (UserExtensions method); a server without it has no badge to show
            $levels = \App\Support\UserExtensions::hasMethod('getImageReceiverOrSender');
            $imageReceiver = $levels ? @$this->getImageReceiverOrSender('receiver_id', 1) : null;
            $imageSender = $levels ? @$this->getImageReceiverOrSender('sender_id', 2) : null;
        } else {
            $imageReceiver = count(self::$vipsReceivedImages) > 0 ? self::$vipsReceivedImages->where('level', @$this->total_received_level)->first() : null;
            $imageSender = count(self::$vipsSenderImages) > 0 ? self::$vipsSenderImages->where('level', @$this->total_sender_level)->first() : null;
        }

        return [
            'frame' => UserPayload::value($this, 'listed_frame', $this->resource, ''),
            'frame_id' => @$this->dress_1,
            'vip' => [
                'level' => @$this->UserVip->level,
                'img' => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'rankImageV2', $this),
                // the icon the user wears and the shape of its picture (width / height), the keys the app's VIP badge reads; none without the store
                ...(\Modules\Profile\Social\Support\ListedVipIcons::available() ? \Modules\Profile\Social\Support\ListedVipIcons::of((int) $this->id) : []),
            ],
            'level' => [
                'receiver_img' => $imageReceiver ? @$imageReceiver->img : '',
                'sender_img' => $imageSender ? @$imageSender->img : '',
                'sender_level' => @$this->total_sender_level ?? 0,
                'receiver_level' => @$this->total_received_level ?? 0,
            ],
            'color_name' => (fn ($c) => is_string($c) ? $c : '')(\App\Support\FeatureCalls::call('vip.card', '', 'colorV2', $this, ['type' => 18])),
        ];
    }
}
