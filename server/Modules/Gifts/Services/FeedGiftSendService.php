<?php

namespace Modules\Gifts\Services;

use Modules\Gifts\Enums\GiftSourceType;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The one-receiver "feed" gift send: a reel or a moment, each with exactly
 * one author and nobody on a mic. Both used to run this exact sequence as
 * two independent copies (RealsUserGiftsController::store,
 * MomentUserGiftsController::store) — same lock order, same transaction
 * shape, same afterCommit-guard-and-log pattern, same GiftPayment/
 * SendGiftService calls — with only the context-specific row (real_user_gifts
 * / moment_user_gifts) and the notification actually differing (see
 * meow-live-backend#331). This is that sequence, once, with those
 * two differences taken as callbacks so each surface stays a thin adapter
 * around its own entity lookup and response shape.
 *
 * Gift lookup/validation (missing params, num < 1, gift not found, lucky-type
 * refusal) deliberately stays in each controller: the two already answer
 * those cases with slightly different status codes today, and unifying the
 * response shape is a separate, user-facing decision from unifying the
 * money-moving sequence this class owns.
 */
class FeedGiftSendService
{
    /**
     * LOCK ORDER: the sender's users row (charge), then the caller's own
     * context row ($recordContextRow, e.g. real_user_gifts/moment_user_gifts),
     * then gift_logs, then the receiver's users row last (update) — copied
     * from GiftLogService::sendGift and not reordered. Taking the receiver
     * before the sender would deadlock against every place send in flight.
     *
     * @param callable(?GiftSourceType): GiftContext $buildContext receives the
     *   source type `charge()` just resolved (coins vs. an owned bag gift) —
     *   GiftContext::reel()/moment() carry it into gift_logs.source_type, so it
     *   cannot be built before the charge runs.
     * @param callable(string): void $recordContextRow fn(string $sourceType) —
     *   writes this surface's own row, called AFTER the charge and BEFORE the
     *   ledger write, exactly where each controller wrote it before.
     * @param callable(): void $notify fired from afterCommit, once the money
     *   has committed — a push cannot be rolled back, and this keeps the HTTP
     *   round trip out of the transaction holding the sender's and the
     *   author's rows. Exceptions are caught and logged here, never allowed to
     *   escape afterCommit (see feedback-after-commit-throw-tells-a-paid-user-
     *   it-failed): the charge and the credit already stand by the time this
     *   runs, so a failed notification must not turn into a 500 for a gift
     *   that was actually paid for and delivered.
     */
    public function send(
        User $sender,
        Gift $gift,
        int $number,
        ?string $type,
        User $receiver,
        callable $buildContext,
        UpdateUserWhenSendGift $updateUserWhenSendGift,
        callable $recordContextRow,
        callable $notify,
        string $notifyFailureLogMessage,
        array $notifyFailureLogContext = [],
    ): void {
        // A banned author earns nothing while the ban stands: refused before any coin moves.
        if ($receiver->uid !== null && app(\App\Services\BanGuard::class)->accountBanned((string) $receiver->uid)) {
            throw new \Modules\Gifts\Exceptions\GiftNotSendableException(__('gifts::api.gift_receiver_banned'));
        }

        $totalPrice = $gift->price * $number;
        $payment = new GiftPayment($updateUserWhenSendGift);

        DB::transaction(function () use (
            $payment,
            $sender,
            $gift,
            $type,
            $number,
            $totalPrice,
            $receiver,
            $buildContext,
            $updateUserWhenSendGift,
            $recordContextRow,
            $notify,
            $notifyFailureLogMessage,
            $notifyFailureLogContext
        ) {
            $payment->assertAffordable($sender, $gift, $type, $number, $totalPrice);
            $payment->assertVipAllowed($sender, $gift, $type, $number);
            $sourceType = $payment->charge($sender, $gift, $type, $number, $totalPrice);

            $recordContextRow($sourceType);

            $batchKey = (new SendGiftService())->send(
                $buildContext($sourceType),
                $gift,
                $number,
                $sender,
                new EloquentCollection([$receiver])
            );

            $updateUserWhenSendGift->awardSent($sender, (int) $totalPrice, $batchKey);
            $updateUserWhenSendGift->recordSentMedal($sender, (int) $totalPrice, (int) $gift->id);
            $updateUserWhenSendGift->update($totalPrice, $receiver, $batchKey);

            // Same shape as VipCommon::createUserVip's fix (2026-09-24): this
            // callback runs from inside DB::transaction()'s own commit(), so an
            // uncaught throw here would escape as if the whole send had failed
            // - after the charge and the credit already stand.
            DB::afterCommit(function () use ($notify, $notifyFailureLogMessage, $notifyFailureLogContext) {
                try {
                    $notify();
                } catch (\Throwable $e) {
                    Log::error($notifyFailureLogMessage, $notifyFailureLogContext + ['exception' => $e]);
                }
            });
        }, attempts: 3);
    }
}
