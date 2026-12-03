import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/session_place.dart';
import 'package:general/src/components/utd_stream/viewer_effects.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_stage_places.dart' show roomFeatureSlug, roomOpenBannerEntry;

/// The room's side of the gifts, through places only: the room imports no gift class. The gifts fill
/// `gift.session` and `lucky_gift.session` (what to draw, what to call) and read `gift.host` and
/// `lucky_gift.host` (what the room answers); the room puts what it gets from them in its own
/// `room.scene.*` places. Every entry here carries the gift's (or the add-on's) feature, so the server
/// switch of the gifts hides all of it at once. Top-level so a container rebuild registers the very same
/// objects again.

/// The key in a scene's `extras` under which the audio room hands a bottom-bar tool the room's gift transport values.
const String giftTransportExtraKey = 'gift_transport';

/// The gifts' running session and the lucky gifts add-on's, as the room reads them. They keep their handlers by wire type under `frames`.
const SessionPlace _gift = SessionPlace('gift.session', handlersKey: 'frames');
const SessionPlace _lucky = SessionPlace('lucky_gift.session', handlersKey: 'frames');

/// The wire types the room hands to the gifts: the gifts' own, and the lucky gifts add-on's.
const List<String> giftWireTypes = ['showGifts', 'showBanner'];
const List<String> luckyWireTypes = [
  'win.lucky.gift.event',
  'endLuckyGiftforReciver',
  'showLuckyGiftAnimation',
  'lucky_gift_winner',
  'play_lucky_gift_winner_sound',
  'lucky_gift_result',
];

/// What the gifts ask of the room: is it being left, is it the screen under the sheet, does the viewer want
/// the gift effects and the expensive-gift banner.
final PlaceEntry roomGiftHostEntry = PlaceEntry(
  id: 'room',
  feature: roomFeatureSlug,
  data: {
    'ending': () => Places.flag('room.stage', 'exiting'),
    'onHostScreen': () => Places.flag('room.stage', 'onStageRoute'),
    'showGiftEffects': ViewerEffects.showGift,
    'showAnnouncements': ViewerEffects.showAnnouncement,
  },
);

/// What the lucky gifts ask of the room: is it being left, and the room's own data channel and chat.
final PlaceEntry roomLuckyHostEntry = PlaceEntry(
  id: 'room',
  feature: roomFeatureSlug,
  data: {
    'ending': () => Places.flag('room.stage', 'exiting'),
    'broadcast': (Map<String, dynamic> frame) =>
        Places.read<void Function(Map<String, dynamic>)>('room.channel', 'sendRoomData')?.call(frame),
    'sendChat': (String type, Map<String, dynamic>? data) =>
        Places.read<void Function(String, Map<String, dynamic>?)>('room.channel', 'sendChat')?.call(type, data),
  },
);

/// The gift animation layers (normal, alpha, svga) over the room.
final PlaceEntry roomGiftOverlay = PlaceEntry(
  id: 'gift',
  order: 10,
  feature: 'gift',
  data: {
    'builder': (BuildContext context, Map<String, Object?> room) => _gift.draw('overlay'),
  },
);

/// The room's gift total in its header.
final PlaceEntry roomGiftTotalHeaderItem = PlaceEntry(
  id: 'gift_total',
  order: 10,
  feature: 'gift',
  data: {
    'builder': (BuildContext context, Map<String, Object?> room) => _gift.draw('total'),
  },
);

/// The gift total as a raw number for the rank widget (`room.stats`): follows the gifts' own number, resolved
/// when somebody listens, so the order the features register in does not matter.
class _GiftTotalMirror implements ValueListenable<String?> {
  ValueListenable<String?>? get _inner => _gift.read<ValueListenable<String?>>('totalStat');
  final Map<VoidCallback, ValueListenable<String?>> _bound = {};

  @override
  String? get value => _inner?.value;

  @override
  void addListener(VoidCallback listener) {
    final inner = _inner;
    if (inner == null) return;
    _bound[listener] = inner;
    inner.addListener(listener);
  }

  @override
  void removeListener(VoidCallback listener) => _bound.remove(listener)?.removeListener(listener);
}

final PlaceEntry roomGiftTotalStat = PlaceEntry(
  id: 'gift_total',
  feature: 'gift',
  data: {'value': _GiftTotalMirror()},
);

/// The gift button in the audio room's own bottom row (the live stream draws its own).
final PlaceEntry roomGiftBottomBarTool = PlaceEntry(
  id: 'gift',
  order: 10,
  feature: 'gift',
  data: {
    'placement': 'bottomBar',
    'builder': (BuildContext context, Map<String, Object?> scene) =>
        _gift.read<Widget Function(Map<String, Object?>)>('button')
            ?.call((scene['extras']! as Map<String, Object?>)[giftTransportExtraKey]! as Map<String, Object?>) ??
        const SizedBox.shrink(),
  },
);

/// A gift announcement among the room's ordinary chat messages: a text that is not one gets null and takes
/// the ordinary comment path.
final PlaceEntry roomGiftChatLine = PlaceEntry(
  id: 'gift_chat_line',
  feature: 'gift',
  data: {
    'builder': (BuildContext context, Map<String, Object?> message, double fontSize) {
      final text = (message['data'] as Map)['text']?.toString() ?? '';
      // null (not a shrunk box) when the text is not a gift: an ordinary message goes its own way
      return _gift.read<Widget? Function(String, double)>('chatLine')?.call(text, fontSize);
    },
  },
);

/// The gift's session along the room's: entering starts it with the price the room handed over under
/// `gift_price` (none, nothing is touched), the rest follow the room.
void enterRoomGifts(Map<String, Object?> room) =>
    _gift.read<void Function(Object?)>('start')?.call((room['extras'] as Map<String, Object?>)['gift_price']);

final PlaceEntry roomGiftSession = PlaceEntry(
  id: 'gift',
  feature: 'gift',
  data: {
    'onEnter': enterRoomGifts,
    'onExit': _gift.hooks().onExit,
    'onMinimize': _gift.hooks().onMinimize,
    'onScreenClosed': _gift.hooks().onScreenClosed,
    'cleanup': _gift.hooks().cleanup,
  },
);

/// The lucky-gift frames the CLIENT that sent the gift publishes (the server publishes none of them), so every member can publish a copy.
const Set<String> luckyFramesOfTheSender = {
  'showLuckyGiftAnimation',
  'endLuckyGiftforReciver',
  'lucky_gift_winner',
  'play_lucky_gift_winner_sound',
};

/// The lucky-gift frames only the SERVER publishes: the big-win banner of the room (`win.lucky.gift.event`, sent by the server when it works the
/// win out). A member who publishes the same frame would show any banner (any amount) to the whole room, so it is refused unless the server
/// published it. The live broadcast already does the same.
const Set<String> luckyFramesOfTheServer = {'win.lucky.gift.event'};

/// May this lucky frame be drawn? A server frame always; a member's only when the frame names its sender AND the identity the room proved
/// for him is that sender, so nobody can animate or sound a win in the name of another person, and leaving the name out is not a way around.
/// All four name their sender (the server the app talks to is updated with it), so a frame without one is refused.
bool luckyFrameIsTheSenders({
  required String type,
  required bool fromServer,
  required String? proven,
  required Object? frameSenderId,
}) {
  if (luckyFramesOfTheServer.contains(type)) return fromServer;
  if (!luckyFramesOfTheSender.contains(type) || fromServer) return true;
  final named = frameSenderId?.toString();
  if (named == null || named.isEmpty) return false;
  return proven != null && proven == named;
}

/// One wire type of the gifts (or the add-on): the room drops it while it is being left, the rest is the
/// feature's handler for that type.
PlaceEntry _wire(String type, String feature, SessionPlace session, {String? source}) => PlaceEntry(
      id: type,
      feature: feature,
      data: {
        // who may publish this type (`server`, `owner`, `moderator`): the room drops a frame of anybody else before the handler
        if (source != null) 'source': source,
        'handle': (Map<String, Object?> message) {
          if (Places.flag('room.stage', 'exiting')) return;
          final data = message['data'] as Map<String, dynamic>;
          if (!luckyFrameIsTheSenders(
            type: type,
            fromServer: message['fromServer'] == true,
            proven: message['senderId']?.toString(),
            frameSenderId: data['senderId'],
          )) {
            return;
          }
          // the lucky gifts decide whether they take a win result from a member (the server can tell them not to) and keep what the server says
          final admit = session.read<bool Function(String, bool, Map<String, dynamic>)>('admit');
          if (admit != null && !admit(type, message['fromServer'] == true, data)) return;
          session.deliver(type, data);
        },
      },
    );

// the gift animation and the expensive-gift banner are the server's alone: a member's `showGifts` / `showBanner` would show every viewer a gift nobody sent
final List<PlaceEntry> roomGiftWireHandlers = [for (final t in giftWireTypes) _wire(t, 'gift', _gift, source: 'server')];
final List<PlaceEntry> roomLuckyWireHandlers = [for (final t in luckyWireTypes) _wire(t, 'lucky', _lucky)];

/// The lucky-gift win celebration, above the other overlays.
final PlaceEntry roomLuckyWinOverlay = PlaceEntry(
  id: 'gift_lucky_win',
  order: 90,
  feature: 'lucky',
  data: {
    'builder': (BuildContext context, Map<String, Object?> room) => _lucky.draw('winOverlay'),
  },
);

/// The lucky-gift layers, over the audio room and the live room alike. Above the gift animations, below the
/// win celebration.
final PlaceEntry roomLuckyLayersOverlay = PlaceEntry(
  id: 'gift_lucky_layers',
  order: 80,
  feature: 'lucky',
  data: {
    'builder': (BuildContext context, Map<String, Object?> room) => _lucky.draw1<bool>('layersOverlay', room['isLive'] == true),
  },
);

/// The lucky-gift win line in the room's chat.
final PlaceEntry roomLuckyWinnerChatLine = PlaceEntry(
  id: 'lucky_gift_winner',
  feature: 'lucky',
  data: {
    'builder': (BuildContext context, Map<String, Object?> message, double fontSize) =>
        _lucky.read<Widget Function(Map<String, dynamic>, double)>('winnerLine')
            ?.call(message['data'] as Map<String, dynamic>, fontSize) ??
        const SizedBox.shrink(),
  },
);

/// Runs after the gift's own listener (order 0): the gift effects stop first, then the lucky session.
final PlaceEntry roomLuckySession = PlaceEntry(
  id: 'lucky',
  feature: 'lucky',
  order: 10,
  data: {
    'onEnter': (Map<String, Object?> room) => _lucky.call('start'),
    'onExit': _lucky.hooks().onExit,
    'onMinimize': _lucky.hooks().onMinimize,
    'onScreenClosed': _lucky.hooks().onScreenClosed,
    'endSession': () => _lucky.end('endSession'),
    'cleanup': _lucky.hooks().cleanup,
  },
);

/// Fills the gifts' places and the room's places the gifts fill.
void registerRoomGiftPlaces() {
  Places.register('gift.host', roomGiftHostEntry);
  Places.register('lucky_gift.host', roomLuckyHostEntry);
  Places.register('gift.open_banner', roomOpenBannerEntry);
  Places.register('lucky_gift.open_banner', roomOpenBannerEntry);
  Places.register('room.stats', roomGiftTotalStat);
  Places.register('room.scene.tool', roomGiftBottomBarTool);
  for (final handler in roomGiftWireHandlers) {
    Places.register('room.scene.wire', handler);
  }
  Places.register('room.scene.overlay', roomGiftOverlay);
  Places.register('room.scene.header', roomGiftTotalHeaderItem);
  Places.register('room.scene.session', roomGiftSession);
  Places.register('room.scene.chat_line', roomGiftChatLine);

  Places.register('room.scene.overlay', roomLuckyWinOverlay);
  Places.register('room.scene.overlay', roomLuckyLayersOverlay);
  Places.register('room.scene.chat_line', roomLuckyWinnerChatLine);
  for (final handler in roomLuckyWireHandlers) {
    Places.register('room.scene.wire', handler);
  }
  Places.register('room.scene.session', roomLuckySession);
}
