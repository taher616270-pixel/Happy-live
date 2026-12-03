import 'package:general/src/features/gift/gift_most_used.dart';
import 'package:general/src/features/gift/domain/entities/gifts_entity.dart';
import 'package:general/src/features/gift/presentation/bloc/gift_bloc/gift_bloc.dart';
import 'dart:async';
import 'package:general/src/features/gift/api.dart';
import 'package:general/src/features/gift/domain/gift_most_used_snapshot.dart';
import 'package:general/src/features/gift/presentation/controller/gift_controller.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/gift_self_heal.dart';
import 'package:general/src/core/base/places.dart';

part 'gift_send_event.dart';
part 'gift_send_state.dart';

/// The one gift send path, for every place.
///
/// Nothing here draws a gift the backend has not confirmed, and — in a place —
/// nothing here draws one at all.
///
/// It used to. On a confirmed send this bloc animated the gift locally from its
/// own catalog row and published its own `showGifts` frame to the place, while
/// the backend, having taken the coins, published a frame of its own that every
/// client threw away. One paid event, two paths, and the one that decided what
/// the place saw was the client's. Owner, 2026-09-04: «المرسِل يشوف هديته فورًا
/// — ده غلط، ده مرفوض. حتى المرسِل ما ينفعش يشوف هديته غير لما تتخصم.»
///
/// Now there is one path. The backend charges, commits, and publishes the
/// frame; the sender renders from that frame like everyone else in the place,
/// and the only thing left here is a watchdog ([GiftSelfHeal]) for the case
/// where the frame never arrives — because a sender who paid and saw nothing is
/// worse than the problem this fixed.
///
/// The HTTP places (a moment, a reel) have no frame to wait for — the backend
/// publishes nothing for them — so there the confirmed send still renders
/// locally, immediately. [GiftTransport.serverPublishesGiftFrame] is which.
class GiftSendBloc extends Bloc<GiftSendEvent, GiftSendState> {
  /// [retryDelays]: how long to wait before each new try of a send that never got an answer (offline, a timeout, a server that stood still).
  /// Every try carries the SAME `Idempotency-Key`, so the server charges the send once however many tries reach it.
  GiftSendBloc({this.retryDelays = const [Duration(milliseconds: 800), Duration(milliseconds: 1600)]}) : super(const GiftSendInitial()) {
    on<SendGiftRequested>(_onSendRequested);
  }

  final List<Duration> retryDelays;

  Future<void> _onSendRequested(
    SendGiftRequested event,
    Emitter<GiftSendState> emit,
  ) async {
    emit(const GiftSendInProgress());

    final request = event.request;
    final transport = event.transport;

    final custom = transport.customSend;
    Future<Either<NetworkExceptions, GiftSendReceipt>> attempt() => custom != null
        ? custom(request)
        : sendGift(contextId: transport.placeId, request: request, target: giftTargetOf(transport));

    var result = await attempt();
    // A tap is never lost to the network: while the answer is "no answer at all" (the server's own refusals carry a body and are final),
    // the same send goes again under the same key.
    for (final wait in retryDelays) {
      final failure = result.fold<NetworkExceptions?>((f) => f, (_) => null);
      if (failure == null || failure.server != null) break;
      await Future<void>.delayed(wait);
      result = await attempt();
    }

    result.fold(
      (failure) {
        // The sender drew its own gift at the tap; the server refused the send, so that gift stops if it is still on the screen.
        GiftController().cancelLocal(request.idempotencyKey);
        emit(GiftSendFailure(
          NetworkExceptions.getErrorMessage(failure),
          retry: failure.server != null
              ? null
              : () {
                  drawForSender(request.gift, request.idempotencyKey);
                  add(event);
                },
        ));
      },
      (receipt) {
        emit(GiftSendSuccess(receipt.message, wasBag: request.isBag));

        // Personal "Most Used" counter — only after a CONFIRMED send. Bag
        // sends are excluded: replaying a bag item from the Most Used tab
        // would charge coins instead of consuming bag inventory.
        final gift = request.gift;
        if (gift?.id != null && !request.isBag) {
          giftMostUsed.record(gift!.id!, gift.toMostUsedJson());
        }

        // Read back the sender's level/experience. The XP itself is awarded
        // server-side; this only refreshes what the sender sees. It lives here
        // and nowhere else: the bloc outlives the gift sheet, so it still
        // refreshes when the user dismisses the sheet mid-send.
        Places.call('levels.refresh', {'what': 'mine'});

        // The balance every other screen reads (Mine, store, wallet) is the
        // wallet's to refresh; the place sheet's own number comes off the gift
        // frame and never reaches it, so Mine kept the pre-send balance (app#154,
        // same family as the store purchase, app#142). The gifts only say that
        // the coins moved; whoever shows them listens (the wallet's balance place).
        unawaited(Places.call('wallet.balance', {'op': 'changed'}).catchError((_) => null));

        transport.creditLocalSend(request);

        final frameId = receipt.frameId;

        GiftController().forgetLocal(request.idempotencyKey);

        // The sender drew this send at the tap ([drawForSender]): nothing is left to wait for or to draw, and the frame of this send (it
        // carries the same `client_nonce`) is not drawn again. Only the place's running total, which the local drawing could not know, is set.
        if (GiftSelfHeal.instance.drawnLocally(request.idempotencyKey)) {
          final total = receipt.placeTotal;
          if (total != null && total.isNotEmpty) di<GiftBloc>().add(UpdatePlaceGiftsPriceEvent(price: total));
          return;
        }

        // The place and the place: the backend has already published
        // the frame this send is going to be drawn from. Wait for it, and only
        // draw it ourselves if it never lands.
        //
        // There is deliberately no affordability re-check in front of this. The
        // old one compared the send against a coin balance the client had
        // snapshotted when the sheet opened, and a stale snapshot suppressed the
        // animation of a send the backend had ALREADY charged — the exact "paid
        // and saw nothing" this whole path exists to prevent. The backend is the
        // only thing that decides whether a send is affordable, and it has just
        // said yes.
        if (transport.serverPublishesGiftFrame && frameId != null) {
          GiftSelfHeal.instance.arm(
            frameId,
            () => _render(request, receipt.placeTotal),
          );
          return;
        }

        // A moment or a reel: nothing is published, so this is the only render
        // there will ever be.
        _render(request, receipt.placeTotal);
      },
    );
  }

  /// The sender's own drawing of the send [nonce], at the moment of the tap, before anything goes to the server (the balance was checked
  /// locally first). Everyone else sees the gift only after the server charged, from the frame; this one is for the sender alone, and the
  /// frame of this same send does not draw it a second time ([GiftSelfHeal.markDrawnLocally]).
  static void drawForSender(GiftsEntity? gift, String nonce) {
    GiftSelfHeal.instance.markDrawnLocally(nonce);
    GiftController().playLocal(pathGift: gift?.showImg ?? '', giftType: gift?.giftType ?? '', nonce: nonce);
  }

  /// Draw the gift from what the sender itself knows.
  ///
  /// Two callers, both of them the exception rather than the rule: an HTTP
  /// place that has no server frame, and the watchdog's fallback when the
  /// server frame for a place send never arrived.
  void _render(GiftSendRequest request, String? placeTotal) {
    final gift = request.gift;
    GiftController().playLocal(
      pathGift: gift?.showImg ?? '',
      giftType: gift?.giftType ?? '',
      accumulatedPrice: placeTotal ?? '',
    );
  }
}
