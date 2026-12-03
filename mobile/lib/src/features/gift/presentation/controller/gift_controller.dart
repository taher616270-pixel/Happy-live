import 'package:general/src/features/gift/presentation/gift_host.dart';
import 'package:general/src/components/value_format/value_format.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/animated_media/entro_signal.dart';
import 'package:general/src/components/utd_stream/catalog_lookup.dart';
import 'package:general/src/features/gift/presentation/bloc/banners_bloc/banners_bloc.dart';
import 'package:general/src/features/gift/presentation/bloc/banners_bloc/banners_event.dart';
import 'package:general/src/features/gift/presentation/queue/gift_queue_manager.dart';

/// The accumulated price field of a `showGifts` frame.
const String _giftsPriceKey = 'gift_price';
const String _messageContent = 'messageContent';
const String _userName = 'userName';
const String _userImge = 'userImge';

class GiftController {
  static final GiftController _instance = GiftController._internal();

  GiftController._internal() {
    // The controller drops its own queues on background. It used to be an
    // app-wide observer's job, but reaching them through `GiftController()` /
    // `di<ShowBannersBloc>()` CREATED the singletons it was trying to drain,
    // for every user who merely pressed home outside a place.
    AppLifecycleSignal.state.addListener(_onLifecycleState);
  }

  factory GiftController() => _instance;

  /// Only `paused`: `inactive` is raised for a control-centre swipe or the app
  /// switcher, and dropping the queue for that loses gifts the user paid for.
  void _onLifecycleState() {
    if (AppLifecycleSignal.state.value != AppLifecycleState.paused) return;
    resetBannerQueue();
    normalGiftsToShow.clear();
  }

  final GiftQueueManager _queueManager = GiftQueueManager();

  /// Backward-compatible access for cache widgets that still read/mutate
  /// `GiftController().normalGiftsToShow`.
  GiftQueueListProxy get normalGiftsToShow => _queueManager.normalGiftsToShow;

  Map<String, dynamic> userIntroData = {
    'user_name_intro': '',
    'user_image_intro': '',
    'user_vip_intro': '',
    'wappelImage': '',
    'wappelType': '',
    'wappelKeyName': {},
  };

  List<Map<String, dynamic>> userBannerData = [];

  /// True while a banner is currently mid-animation. The queue is strictly
  /// sequential: ONLY the banner widget's teardown (whenComplete / skip) clears
  /// this and pulls the next entry. enqueueBanner never re-emits the head while
  /// a banner is showing — re-emitting a fresh `_ts` copy to the keyless host
  /// made Flutter reuse the same State (no initState/animation), so a second
  /// rapid win never ran its own cycle and two wins collapsed into one visible
  /// banner (and an in-place banner could starve to nothing). See app.dart keys.
  bool _isShowing = false;

  /// Monotonic per-banner sequence id. Stamped on every enqueued banner and
  /// used as the host widget's ValueKey so each banner — even two wins with the
  /// same coin value — gets a distinct widget identity and its own State.
  int _bannerSeq = 0;

  // ─── Banner management ────────────────────────────────────────────────

  void enqueueBanner(Map<String, dynamic> banner, String type) {
    banner['bannerType'] = type;
    // Unique identity per enqueued banner so two distinct wins never merge,
    // regardless of equal coin value or sort ties.
    banner['_seq'] = ++_bannerSeq;
    userBannerData.add(banner);

    userBannerData.sort((a, b) {
      final aCoins = _getCoinsValue(a);
      final bCoins = _getCoinsValue(b);
      return bCoins.compareTo(aCoins);
    });

    // Only kick the queue if nothing is animating; otherwise the in-flight
    // banner's teardown will pull this one next. This is what prevents the
    // re-entrant re-emit that starved the keyless host.
    if (!_isShowing) showNextBanner();
  }

  /// Called by the banner widget teardown (whenComplete / skip) after it has
  /// removed the head. Clears the in-flight flag and shows the next banner, or
  /// leaves the queue idle when empty.
  void advanceQueue() {
    _isShowing = false;
    if (userBannerData.isNotEmpty) showNextBanner();
  }

  /// The banner on screen is done (or cannot animate): empties the screen, drops
  /// the head and, after a beat, shows the next one. What a banner widget did
  /// by hand when its animation ended.
  void dismissCurrentBanner() {
    di<ShowBannersBloc>().add(const ShowBannerInAppEvent(bannerData: {}));
    if (userBannerData.isNotEmpty) userBannerData.removeAt(0);
    Future.delayed(const Duration(milliseconds: 300), advanceQueue);
  }

  /// Clears the queue AND the in-flight flag in one step. Call this on place
  /// teardown / background instead of `userBannerData.clear()` alone — a bare
  /// clear that left `_isShowing` true would block every future banner because
  /// enqueueBanner only kicks the queue when nothing is showing.
  void resetBannerQueue() {
    userBannerData.clear();
    _isShowing = false;
    di<ShowBannersBloc>().add(const ShowBannerInAppEvent(bannerData: {}));
  }

  int _getCoinsValue(Map<String, dynamic> banner) {
    final type = banner['bannerType'];
    switch (type) {
      case 'lucky':
        return convertFromAbbreviatedString(banner['per'].toString());
      case 'game':
        return convertFromAbbreviatedString(banner['coins'] ?? "0");
      case 'normal':
        final gift = banner['gift'];
        final numGift = gift is Map ? gift['num_gift'] : banner['num_gift'];
        return convertFromAbbreviatedString('${numGift ?? 0}');
      default:
        return 0;
    }
  }

  String _getBannerSpeed() {
    return userBannerData.length < 5 ? 'normal' : 'fast';
  }

  void showNextBanner() {
    if (userBannerData.isEmpty) {
      _isShowing = false;
      return;
    }
    _isShowing = true;
    final banner = userBannerData[0];
    banner['speed'] = _getBannerSpeed();
    // Copy the map and stamp a unique key so the Equatable state in
    // ShowBannersBloc always differs from the previous emission —
    // even if two identical gifts arrive back-to-back.
    final copy = Map<String, dynamic>.from(banner);
    copy['_ts'] = DateTime.now().microsecondsSinceEpoch;
    di<ShowBannersBloc>().add(ShowBannerInAppEvent(bannerData: copy));
  }

  // ─── User entry animation ─────────────────────────────────────────────

  userEntro(
    Map<String, dynamic> result,
    Map<String, dynamic> userIntroData,
  ) async {
    // Id 0 / missing = the user wears no wabble: no banner, only the chat line
    // (app#201). Never stand in the catalog's default for them.
    final wabbleId = int.tryParse('${result[_messageContent]['wabbleId']}') ?? 0;
    final CatalogItem? wabble = CatalogLookup.find('entrance', wabbleId);

    userIntroData['user_name_intro'] = result[_messageContent][_userName];
    userIntroData['user_image_intro'] = result[_messageContent][_userImge];
    userIntroData['wappelImage'] = wabble?.image ?? '';
    userIntroData['wappelType'] = wabble?.imageType ?? '';
    userIntroData['wappelKeyName'] = wabble?.keyJson ?? {};

    final wappelMap = {
      'user_name_intro': result[_messageContent][_userName],
      'user_image_intro': result[_messageContent][_userImge],
      'wappelImage': wabble?.image ?? '',
      'wappelType': wabble?.imageType ?? '',
      'wappelKeyName': wabble?.keyJson ?? {},
    };

    final item = GiftQueueItem(
      uniqueId: _queueManager.generateUniqueId(),
      pathGift: result[_messageContent]['entroImg'] ?? '',
      giftType: result[_messageContent]['entroType'] ?? 'image',
      isIntro: true,
      isShowIntroFullScreen: true,
      wappelData: wappelMap,
    );

    if (_queueManager.isEmpty) {
      EntroSignal.showEntro.value = wappelMap;
      userIntroData['user_vip_intro'] = '${result[_messageContent]["userVip"]}';
    }

    _queueManager.enqueue(item);
  }

  // ─── Gift display ─────────────────────────────────────────────────────

  /// Queue one gift animation. This is the core playback entry point: it takes
  /// the gift itself, not a wire frame, so a place that has no data channel
  /// (a moment, a reel) reaches the same queue as a place does.
  ///
  /// [giftType] is the catalog's raw type string (`svga` / `mp4` / `vap` /
  /// `alpha` / …); [GiftQueueItem.showGiftType] is the single place that maps
  /// it to a player. Callers must not do that mapping themselves.
  ///
  /// [nonce] names the send this gift is the sender's own drawing of, so a refused send can take it back ([cancelLocal]).
  void playLocal({
    required String pathGift,
    required String giftType,
    bool isFamousGift = false,
    String accumulatedPrice = '',
    String? nonce,
  }) {
    if (!GiftHost.showGiftEffects) return;

    final id = _queueManager.generateUniqueId();
    if (nonce != null) {
      _localByNonce[nonce] = id;
      // a combo that never gets an answer must not grow this without end
      while (_localByNonce.length > _localCap) {
        _localByNonce.remove(_localByNonce.keys.first);
      }
    }
    _queueManager.enqueue(
      GiftQueueItem(
        uniqueId: id,
        pathGift: pathGift,
        isFamousGift: isFamousGift,
        giftType: giftType,
        placeGiftsPrice: accumulatedPrice,
      ),
    );
  }

  static final Map<String, String> _localByNonce = {};
  static const int _localCap = 100;

  /// How many sends still have their own drawing on record (a confirmed or refused send is forgotten).
  @visibleForTesting
  static int get localCount => _localByNonce.length;

  @visibleForTesting
  static void resetLocal() => _localByNonce.clear();

  /// The send [nonce] was confirmed: its drawing stays, and the record of it goes.
  void forgetLocal(String nonce) => _localByNonce.remove(nonce);

  /// The server refused the send [nonce]: the gift the sender drew for it stops if it is still on the screen.
  void cancelLocal(String nonce) {
    final id = _localByNonce.remove(nonce);
    if (id != null) _queueManager.cancel(id);
  }

  /// Queue the animation described by a `showGifts` frame.
  ///
  /// Rendering only. Everything the frame carries that is NOT the animation —
  /// the sender's balance, the PK bars, the guest counter, charisma — is
  /// applied by GiftMessageHandler before this is called, because those must
  /// land whether or not this client is drawing the gift.
  void showGifts(Map<String, dynamic> result) {
    try {
      Methods.printLog('ShowGifts: ShowGifts called with result = $result');

      // Decode the wire frame, then hand it to the one playback entry point.
      playLocal(
        pathGift: result[_messageContent]['showGift'] ?? '',
        giftType: result[_messageContent]['type'].toString(),
        accumulatedPrice:
            result[_messageContent][_giftsPriceKey]?.toString() ?? '',
      );
    } catch (e, stack) {
      Methods.printLog('ShowGifts: ERROR in ShowGifts: $e');
      Methods.printLog('ShowGifts: Stack trace:\n$stack');
    }
  }
}
