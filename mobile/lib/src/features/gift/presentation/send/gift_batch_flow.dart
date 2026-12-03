import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/features/gift/domain/entities/gifts_entity.dart';
import 'package:general/src/features/gift/domain/gift_affordability.dart';
import 'package:general/src/features/gift/domain/gift_combo_session.dart';
import 'package:general/src/features/gift/domain/gift_self_heal.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';
import 'package:general/src/features/gift/presentation/controller/gift_controller.dart';
import 'package:general/src/features/gift/presentation/send/gift_send_bloc.dart';

/// What the gifts box does with a combo, in one place the box only forwards to: the three moments of a batch (a tap is judged, the
/// first tap is drawn, the batch is sent), with no widget in it.
class GiftBatchFlow {
  const GiftBatchFlow._();

  /// Whether a tap of [add] gifts on top of the [open] already tapped may go: somebody is selected and the balance (or the bag) covers
  /// ALL of them, not only the new tap. Null = it may go.
  static GiftSendRefusal? refuseTap({
    required int unitPrice,
    required int add,
    required int open,
    required int recipientCount,
    required int myCoins,
    required bool isBag,
  }) => refuseGiftSend(unitPrice: unitPrice, totalUnits: open + add, recipientCount: recipientCount, myCoins: myCoins, isBag: isBag);

  /// The first tap of a batch: the sender sees its own gift at once, under the batch's key.
  static void start({required GiftsEntity? gift, required GiftComboBatch batch}) => GiftSendBloc.drawForSender(gift, batch.nonce);

  /// The request of a batch: [GiftComboBatch.units] gifts (never the number of taps) under the batch's own `Idempotency-Key`.
  static GiftSendRequest requestOf({
    required GiftComboBatch batch,
    required GiftsEntity? gift,
    required String giftId,
    required List<String> recipientIds,
    required List<String> recipientNames,
    required String giftType,
    required int myCoins,
  }) => GiftSendRequest(
    giftId: giftId,
    gift: gift,
    count: batch.units.toString(),
    unitPrice: gift?.price ?? 0,
    pickedCount: batch.units,
    recipientIds: recipientIds,
    recipientNames: recipientNames,
    giftType: giftType,
    myCoins: myCoins,
    idempotencyKey: batch.nonce,
  );

  /// The batch is complete. The balance of THIS moment is checked against the whole batch: if it no longer covers it nothing is sent, the
  /// sender's own drawing is taken back and the refusal is returned. Otherwise the batch goes as ONE request on [bloc].
  ///
  /// The key of the batch is made fresh in the self-heal memory here, so a combo that lasted longer than the memory still does not draw
  /// the frame of its own send a second time.
  static GiftSendRefusal? flush({
    required GiftComboBatch batch,
    required GiftsEntity? gift,
    required String giftId,
    required List<String> recipientIds,
    required List<String> recipientNames,
    required String giftType,
    required int myCoins,
    required GiftTransport transport,
    required GiftSendBloc bloc,
  }) {
    final refusal = refuseGiftSend(
      unitPrice: gift?.price ?? 0,
      totalUnits: batch.units,
      recipientCount: recipientIds.length,
      myCoins: myCoins,
      isBag: giftType == TypeGift.bag.value,
    );
    if (refusal != null) {
      GiftController().cancelLocal(batch.nonce);
      return refusal;
    }

    GiftSelfHeal.instance.markDrawnLocally(batch.nonce);
    bloc.add(
      SendGiftRequested(
        transport: transport,
        request: requestOf(
          batch: batch,
          gift: gift,
          giftId: giftId,
          recipientIds: recipientIds,
          recipientNames: recipientNames,
          giftType: giftType,
          myCoins: myCoins,
        ),
      ),
    );
    return null;
  }
}
