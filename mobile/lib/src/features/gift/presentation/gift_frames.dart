import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/gift_frame_dedup.dart';
import 'package:general/src/features/gift/domain/gift_self_heal.dart';
import 'package:general/src/features/gift/presentation/controller/gift_controller.dart';
import 'package:general/src/features/gift/presentation/gift_host.dart';

const String _content = 'messageContent';

/// The gift frames a place's data channel carries: the gift itself and the
/// expensive-gift banner. The place that hosts the channel hands a frame of
/// these types to [showGifts] / [showAnnouncement]'s handler; it decides when to
/// ignore one (leaving, say). The lucky-gift frames are the lucky gifts add-on's.
///
/// A frame can come from any member, so every handler reads its payload
/// defensively; a failing one is reported by the host, never thrown.
class GiftFrames {
  GiftFrames({GiftController? giftController, DateTime Function() clock = DateTime.now})
      : _giftController = giftController,
        _giftFrameDedup = GiftFrameDedup(window: frameDedupWindow, clock: clock);

  final GiftController? _giftController;

  GiftController get _gifts => _giftController ?? GiftController();

  /// Duplicate deliveries of the SAME server gift frame, keyed on the id the
  /// backend stamps on it. The engine can hand one frame over more than once
  /// (observed 3x in 76 ms on the lucky path), and a gift frame that lands
  /// twice would score the PK bars twice and animate twice.
  ///
  /// The window is far wider than the lucky one because this is not guarding a
  /// burst: it is guarding a re-delivery that can arrive minutes later
  /// (30 seconds was too short), and an id is only ever used once so a stale
  /// entry can never collide.
  static const Duration frameDedupWindow = Duration(minutes: 5);

  final GiftFrameDedup _giftFrameDedup;

  static const String showGifts = 'showGifts';
  static const String showAnnouncement = 'showBanner';

  String get _me => MyDataModel.getInstance().id.toString();

  /// Every gift wire type with the handler that takes it (the handler takes the frame's `data`).
  Map<String, void Function(Map<String, dynamic>)> get handlers => {
        showGifts: showGiftsFrame,
        showAnnouncement: showBannerFrame,
      };

  void showGiftsFrame(Map<String, dynamic> data) {
    final result = <String, dynamic>{_content: data};
    final frameId = data['frame_id']?.toString();

    // One delivery of one frame gets counted once. Without this a re-delivered
    // frame adds the same gift to the PK bars again.
    if (frameId != null && _giftFrameDedup.isDuplicate(frameId)) return;

    // Whether this client should DRAW the gift. False only for the sender, and
    // only when its watchdog already gave up waiting for this frame and drew
    // the gift itself; everything below still runs, because none of it was
    // credited by that fallback.
    final animate = frameId == null || GiftSelfHeal.instance.claim(frameId, clientNonce: data['client_nonce']?.toString());

    // Announced ahead of the animation gate and regardless of the user's
    // gift-effect preference: a viewer who disabled gift animations still sees
    // the right totals, and a sender whose watchdog already drew this gift
    // still sees the coins leave. Runs on every client, the sender included.
    _announceSent(data);

    // Price update + animation are handled by a single composite event emitted
    // inside GiftQueueManager when the gift starts playing.
    // A frame that carries no gift and no running total (a lucky one that only brings a new rank) has nothing to queue; one that
    // carries the total goes in as it always did (the total of the broadcast's header follows the queue).
    final drawsAGift = (data['showGift']?.toString() ?? '').isNotEmpty || data.containsKey('gift_price');
    if (animate && drawsAGift && GiftHost.showGiftEffects) {
      _gifts.showGifts(result);
    }
  }

  /// The expensive-gift banner over the data channel, shown unless the user
  /// EXPLICITLY disabled banners (`!= false`: a user who never toggled it on
  /// still sees it, and the out-of-session copy is suppressed in a session).
  void showBannerFrame(Map<String, dynamic> data) {
    final banner = data['gift'];
    if (banner is Map &&
        banner.isNotEmpty &&
        banner['num_gift'] != null &&
        GiftHost.showAnnouncements) {
      _gifts.enqueueBanner({'gift': Map<String, dynamic>.from(banner)}, 'normal');
    }
  }

  /// Tells whoever fills the `gift.sent` place that a gift was sent, with what
  /// the frame carries: `receiverIds` (List<String>), `value` (price x quantity
  /// credited to each receiver, int), and `myCoins` (String, only when the
  /// sender is the signed-in user: the balance after the debit, straight off
  /// the frame that spent it) and `frame` (the frame as it arrived, for a filler
  /// that reads a key of its own off it). Runs on every client, the sender included, and
  /// regardless of the user's gift-effect preference: a viewer who disabled
  /// gift animations must still see the correct totals. The gifts know none of
  /// the fillers.
  void _announceSent(Map<String, dynamic> content) {
    final rawReceivers = content['receiver_id'];
    final receiverIds = rawReceivers is List
        ? rawReceivers.map((e) => e.toString()).where((e) => e.isNotEmpty).toList()
        : <String>[];
    final coins = content['send_id'].toString() == _me
        ? content['coins']?.toString()
        : null;
    final context = PlaceContext({
      'receiverIds': receiverIds,
      'value': (content['userGiftTP'] as num?)?.toInt() ?? 0,
      'myCoins': (coins != null && coins.isNotEmpty) ? coins : null,
      'frame': content,
    });
    for (final entry in Places.entries(giftSentPlace)) {
      entry.get<void Function(PlaceContext)>('handle')?.call(context);
    }
  }
}

/// The place the gifts announce a sent gift in.
const String giftSentPlace = 'gift.sent';

/// Top-level so a container rebuild registers the very same objects again.
final GiftFrames giftFrames = GiftFrames();
