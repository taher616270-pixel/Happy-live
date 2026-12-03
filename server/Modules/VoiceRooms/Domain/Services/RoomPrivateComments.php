<?php

namespace Modules\VoiceRooms\Domain\Services;

use App\Domain\Repositories\UserRepository;
use App\Helpers\Common;
use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use Modules\Wallet\Enum\UserCoinLogType;

/**
 * The paid private comment to a user in a room.
 */
class RoomPrivateComments
{
    public function __construct(
        private readonly RoomRepository $repository,
        private readonly UserRepository $userRepository,
        private readonly RoomReads $reads,
        private readonly RoomCoinCharge $charge,
    ) {}

    public function privateComment($toUserId, $message, $ownerId, $fromUser)
    {
        $toUser = $this->userRepository->findById($toUserId);

        $price = Common::getConfig('private_comment_price') ?? 100;

        $room = $this->reads->findRoomUser($ownerId);
        if (!$room)  throw new \Exception(__('room not founded'));

        // Paid for first, delivered second. The old order wrote the message row
        // and only then charged - and it charged by assigning the balance it
        // had read off a model the auth middleware resolved at the top of the
        // request. That absolute write erased anything that committed in
        // between: measured, a 500-coin gift arriving mid-request left 900
        // where 1400 was correct.
        // voice-room/meow-live-backend#42: this used to pass no ledger type
        // at all, so the 100-coin charge moved the balance but left no
        // user_coin_logs row explaining why.
        $this->charge->chargeCoins($fromUser, (int) $price, UserCoinLogType::PRIVATE_COMMENT, __('not enough coins'));

        $this->createPrivetMessage($fromUser->id, $toUserId, $message, $price);

        return [$toUser, $price];
    }

    public function createPrivetMessage($fromUserId, $toUserId, $message, $price)
    {
        return $this->repository->createPrivetMessage($fromUserId, $toUserId, $message, $price);
    }
}
