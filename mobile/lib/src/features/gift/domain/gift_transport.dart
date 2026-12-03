import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'package:general/src/features/gift/gift_types.dart';
// The contract between the gift core and every place that can receive gifts.
// It belongs to the gift feature. A place (place, moment, reel) does not
// implement it: it hands the gift feature a map of plain values and callbacks
// under the `gift.open` action (see [PlaceGiftTransport] for the keys), and the
// gift feature wraps that map in a [GiftTransport] of its own.
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/entities/gifts_entity.dart';

/// The listenable a place with nothing to pick hands the recipient picker: it
/// never fires, because a fixed-recipient place's recipient never changes.
final Listenable noRecipientUpdates = ValueNotifier<int>(0);

/// One paid gift send, described without any reference to where it is going.
///
/// The gift core builds this from the sheet's selection; only a [GiftTransport]
/// turns it into a request its own backend endpoint understands.
class GiftSendRequest extends Equatable {
  /// Catalog id of the gift being sent.
  final String giftId;

  /// The catalog row itself — needed for the local animation (`showImg`,
  /// `giftType`) and for the personal "Most Used" snapshot.
  final GiftsEntity? gift;

  /// Total units to charge for: the picked count already multiplied by any
  /// combo multiplier. Sent to the backend as-is.
  final String count;

  /// Coin price of a single unit, per recipient.
  final int unitPrice;

  /// The count the user picked in the sheet, before the combo multiplier.
  /// Only the affordability check uses it.
  final int pickedCount;

  /// Who receives the gift. Empty for places that have a single implicit
  /// recipient (a moment's author, a reel's author).
  final List<String> recipientIds;

  /// Display names of [recipientIds], in the same order.
  final List<String> recipientNames;

  /// [TypeGift] value of the tab the gift came from — `bag` sends consume
  /// inventory instead of coins, which changes both the endpoint flag and
  /// whether the send counts towards "Most Used".
  final String giftType;

  /// The sender's coin balance when the send was requested.
  final int myCoins;

  /// The `Idempotency-Key` of this send: made once, when the tap makes the request, and carried by every route the request goes
  /// through (the gift route, the general send, a moment, a reel) so the server charges a repeat of this same request once. A new
  /// tap is a new request and so a new key; gifts are sent repeatedly on purpose, so it is never derived from the gift or the place.
  final String idempotencyKey;

  GiftSendRequest({
    required this.giftId,
    required this.gift,
    required this.count,
    required this.unitPrice,
    required this.pickedCount,
    required this.recipientIds,
    required this.recipientNames,
    required this.giftType,
    required this.myCoins,
    String? idempotencyKey,
  }) : idempotencyKey = idempotencyKey ?? IdempotencyKey.generate();

  /// Bag sends consume inventory, not coins.
  bool get isBag => giftType == TypeGift.bag.value;

  /// Coins this send costs the sender.
  int get totalCost => unitPrice * (int.tryParse(count) ?? 0);

  @override
  List<Object?> get props => [
        giftId,
        gift,
        count,
        unitPrice,
        pickedCount,
        recipientIds,
        recipientNames,
        giftType,
        myCoins,
        idempotencyKey,
      ];
}

/// What the backend said about a completed send, normalised across places.
///
/// Each place's endpoint answers in its own shape (the place returns a
/// `BaseResponse<SendGiftModel>`, a moment returns a bare string); the
/// transport is what flattens that down to this.
class GiftSendReceipt extends Equatable {
  final String message;

  /// Id of the in-place `showGifts` frame the backend is publishing for this
  /// send, or null where the place has no realtime frame at all (a moment, a
  /// reel) or the backend predates the field.
  ///
  /// The sender never draws from this receipt directly. It arms a watchdog on
  /// this id and draws ONLY if that frame never arrives — see
  /// [GiftSelfHeal].
  final String? frameId;

  /// The place's authoritative running gift total after this send, as the
  /// backend computed it. Used only by the watchdog's fallback render, so a
  /// self-healed gift still shows the same number the frame would have.
  final String? placeTotal;

  const GiftSendReceipt(this.message, {this.frameId, this.placeTotal});

  @override
  List<Object?> get props => [message, frameId, placeTotal];
}

/// A place that can receive gifts.
///
/// This is the ONLY thing the gift core knows about "where". The catalog,
/// prices, balance, send state, the animation queue and the sounds are all
/// place-independent and live in the core; everything that differs between an
/// place, a place, a moment or a reel is behind this interface.
///
/// Adding gifts to a new place means writing one implementation of this and
/// handing it to the gift sheet. It must not mean touching the core.
typedef GiftSender = ResultFuture<GiftSendReceipt> Function(
    GiftSendRequest request);

/// What the place's id names for the server (null = the default place, 'stream' for a stream_id).
String? giftTargetOf(GiftTransport transport) => transport is PlaceGiftTransport ? transport.target : null;

abstract interface class GiftTransport {
  /// Identifies the place on the wire — a place id, a moment id, a reel id.
  String get placeId;

  /// Who owns the place: the place's owner, the moment's author, the reel's
  /// author. The recipient rows highlight them, and lucky sends are attributed
  /// to them.
  String get ownerId;

  /// Lucky gifts fly to a seat, so only places that seat people offer them.
  /// The sheet hides the lucky-gift category where this is false.
  ///
  /// There is deliberately no matching question about the bag. The bag holds
  /// gifts the sender already owns, and owning one does not depend on where it
  /// is sent, so the bag tab is offered in every place and every place spends
  /// it the same way (backend: `App\Classes\Gifts\GiftPayment`).
  bool get supportsLuckyGifts;

  /// Coin value a lucky run must reach before the place is TOLD about it: the
  /// admin's `lucky_gift_coins` setting, which every place receives in its own
  /// enter-place response.
  ///
  /// Null means nothing is announced. It is deliberately not `0`: a missing
  /// setting read as zero turns EVERY win into a place-wide announcement, and
  /// that is exactly what a place without an audio seat map did while this was read from the
  /// place singleton — the live entry builds that singleton from the
  /// home-list entity, which never carries the setting.
  int? get luckyWinAnnounceThreshold;

  /// The live source the recipient picker watches for changes — the audio
  /// place's seat list, the place seat list. A place with a
  /// [hasFixedRecipient] has nothing to watch and returns [noRecipientUpdates].
  Listenable get recipientsListenable;

  /// Who the sender may gift right now, in the order the picker shows them.
  ///
  /// This is the ONLY thing that decides who is offered: the place
  /// occupied mic seats in seat order, a stage's host followed by its
  /// on-stage guests. Read fresh on every [recipientsListenable] tick, so a
  /// transport stays a stateless value object the call sites can build inline.
  List<GiftRecipient> currentRecipients();

  /// The 1-based mic-seat number the picker stamps on [userId]'s avatar, or
  /// null where the place has no numbered seats. A stage is a video
  /// tile, not a seat grid, so a number there would always read "0".
  int? seatOf(String userId);

  /// Whether the gift always goes to [ownerId] with nothing to choose.
  ///
  /// A feed place — a moment, a reel — has exactly one person to gift, so the
  /// sheet skips the recipient row and pre-selects them. A place lets the sender
  /// pick who on the mics receives, so it shows the picker.
  bool get hasFixedRecipient;

  /// How a place that has its own paid endpoint sends (a moment, a reel).
  /// Null for the realtime places (place, place): the gift
  /// sheet sends those through the gift endpoint itself, to [placeId]. The
  /// backend is the only thing that moves coins; nothing in the core may
  /// shortcut this.
  GiftSender? get customSend;

  /// Whether the BACKEND publishes this place's gift frame.
  ///
  /// True for the realtime places (place, place): the backend
  /// publishes one `showGifts` frame per paid send, after the debit has
  /// committed, and every client in the place — the sender included — renders
  /// from it. The sender draws nothing of its own; it waits.
  ///
  /// False for the HTTP places (a moment, a reel): nothing is published for
  /// them at all, so the sender's local render is the only one there is and it
  /// happens as soon as the backend confirms the charge.
  ///
  /// This used to be `broadcast()`, a method that put the sender's own copy of
  /// the gift on the data channel. That made two paths for one paid event —
  /// the client's copy is what everyone animated, and the backend's copy was
  /// thrown away — so a client, not the ledger, decided what a place saw.
  bool get serverPublishesGiftFrame;

  /// Place-local bookkeeping for a gift the local user just sent, for the
  /// things the server frame does NOT carry.
  ///
  /// Everything the frame does carry — PK bars, the per-guest counter, the
  /// place total, the sender's balance — is credited from the frame on every
  /// client including the sender, so crediting it here as well would count it
  /// twice.
  void creditLocalSend(GiftSendRequest request);
}

/// Someone a gift can be sent to, as the gift picker needs to know them: who,
/// what to call them, and a picture when the place already has one. A plain
/// value - the places (the place seats, the place) build it from
/// whatever their own kit calls a participant, so the base and the gift
/// feature never name a place kit.
class GiftRecipient extends Equatable {
  const GiftRecipient({required this.id, required this.name, this.avatar});

  final String id;
  final String name;

  /// The picture the place carries for this person; null or empty when it has
  /// none (the picker then asks for the profile).
  final String? avatar;

  @override
  List<Object?> get props => [id, name, avatar];
}


/// The gift feature's [GiftTransport] over what a place handed it, a map of plain values and callbacks (the place knows
/// no gift type). The keys:
///
///   placeId, ownerId                  String
///   target                            String  absent, or 'stream': what placeId names for the server
///   supportsLuckyGifts                bool
///   hasFixedRecipient                 bool
///   serverPublishesGiftFrame          bool
///   luckyWinAnnounceThreshold         int? Function()
///   extras                            Map<String, dynamic>? Function()   (the place's answer; the gift reads its own keys)
///   recipientsListenable              Listenable Function()
///   currentRecipients                 List<Map<String, Object?>> Function()   each {id, name, avatar}
///   seatOf                     int? Function(String userId)
///   customSend                        Future<Map<String, Object?>> Function(Map<String, Object?> request)? ; the answer
///                                     is {failure: NetworkExceptions} or {message, frameId?, placeTotal?}
///   creditLocalSend                   void Function(Map<String, Object?> request)
///
/// A request map carries giftId, gift (the catalog row), count, unitPrice, pickedCount, recipientIds, recipientNames,
/// giftType, myCoins, isBag and totalCost.
class PlaceGiftTransport implements GiftTransport {
  const PlaceGiftTransport(this.values);

  final Map<String, Object?> values;

  /// A request as the place sees it: plain values.
  static Map<String, Object?> requestMap(GiftSendRequest r) => {
        'giftId': r.giftId,
        'gift': r.gift,
        'giftImage': r.gift?.img ?? '',
        'giftName': r.gift?.name ?? '',
        'count': r.count,
        'unitPrice': r.unitPrice,
        'pickedCount': r.pickedCount,
        'recipientIds': r.recipientIds,
        'recipientNames': r.recipientNames,
        'giftType': r.giftType,
        'myCoins': r.myCoins,
        'isBag': r.isBag,
        'totalCost': r.totalCost,
        'idempotencyKey': r.idempotencyKey,
      };

  T? _fn<T>(String key) {
    final v = values[key];
    return v is T ? v : null;
  }

  @override
  String get placeId => '${values['placeId'] ?? ''}';

  @override
  String get ownerId => '${values['ownerId'] ?? ''}';

  /// What [placeId] names on the server: null (the default place) or 'stream' (the id is its stream_id).
  String? get target => values['target'] as String?;

  @override
  bool get supportsLuckyGifts => values['supportsLuckyGifts'] == true;

  @override
  bool get hasFixedRecipient => values['hasFixedRecipient'] == true;

  @override
  bool get serverPublishesGiftFrame => values['serverPublishesGiftFrame'] == true;

  @override
  int? get luckyWinAnnounceThreshold {
    final own = _fn<int? Function()>('luckyWinAnnounceThreshold')?.call();
    if (own != null) return own;
    // The place's answer carries the setting under the gift feature's own key; the place names no gift key itself.
    final raw = _fn<Map<String, dynamic>? Function()>('extras')?.call()?['lucky_gift_coins'];
    return raw == null ? null : int.tryParse(raw.toString());
  }

  @override
  Listenable get recipientsListenable =>
      _fn<Listenable Function()>('recipientsListenable')?.call() ?? noRecipientUpdates;

  @override
  List<GiftRecipient> currentRecipients() {
    final rows = _fn<List<Map<String, Object?>> Function()>('currentRecipients')?.call() ?? const [];
    return [
      for (final r in rows)
        GiftRecipient(id: '${r['id']}', name: '${r['name'] ?? ''}', avatar: r['avatar'] as String?),
    ];
  }

  @override
  int? seatOf(String userId) => _fn<int? Function(String)>('seatOf')?.call(userId);

  @override
  GiftSender? get customSend {
    final send = _fn<Future<Map<String, Object?>> Function(Map<String, Object?>)>('customSend');
    if (send == null) return null;
    return (request) async {
      final answer = await send(requestMap(request));
      final failure = answer['failure'];
      if (failure is NetworkExceptions) return Left(failure);
      return Right(GiftSendReceipt(
        '${answer['message'] ?? ''}',
        frameId: answer['frameId'] as String?,
        placeTotal: answer['placeTotal'] as String?,
      ));
    };
  }

  @override
  void creditLocalSend(GiftSendRequest request) =>
      _fn<void Function(Map<String, Object?>)>('creditLocalSend')?.call(requestMap(request));
}
