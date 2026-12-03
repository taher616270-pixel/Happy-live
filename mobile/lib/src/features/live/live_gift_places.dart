import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/session_place.dart';
import 'package:general/src/components/utd_stream/viewer_effects.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/features/live/live_session_impl.dart';

/// The broadcast's side of the gifts, through places only: the live feature imports no gift class. The gifts fill `gift.session` and
/// `lucky_gift.session` (what to draw, what to call) and read `gift.host` and `lucky_gift.host` (what the broadcast answers); the broadcast puts
/// what it gets from them in its own slots (overlays, header, wire handlers, session hooks). Every entry carries the gift's (or the add-on's)
/// feature, so the server switch of the gifts hides all of it at once. Top-level so a container rebuild registers the very same objects again.
///
/// The gift frames are the SERVER's: every member of a broadcast may publish data, so a frame a member published never reaches the gifts (the one
/// exception, four lucky-gift frames the sending client still publishes, is [_senderMayTell]).

/// The gifts' running session and the lucky gifts add-on's, as the broadcast reads them. They keep their handlers by wire type under `frames`.
const SessionPlace _gift = SessionPlace('gift.session', handlersKey: 'frames');
const SessionPlace _lucky = SessionPlace('lucky_gift.session', handlersKey: 'frames');

/// The wire types the broadcast hands to the gifts, and to the lucky gifts add-on.
const List<String> liveGiftWireTypes = ['showGifts', 'showBanner'];
const List<String> liveLuckyWireTypes = [
  'win.lucky.gift.event',
  'endLuckyGiftforReciver',
  'showLuckyGiftAnimation',
  'lucky_gift_winner',
  'play_lucky_gift_winner_sound',
  'lucky_gift_result',
];

bool _exiting() => LiveEngineSession.instance.isExitingRoom;

/// What the gifts ask of the broadcast: is it being left, is it the screen under the sheet, does the viewer want the gift effects and the
/// expensive-gift banner.
final PlaceEntry liveGiftHostEntry = PlaceEntry(
  id: 'live',
  feature: 'live',
  data: {
    'ending': _exiting,
    'onHostScreen': () => Places.flag('room.stage', 'onStageRoute'),
    'showGiftEffects': ViewerEffects.showGift,
    'showAnnouncements': ViewerEffects.showAnnouncement,
  },
);

/// What the lucky gifts ask of the broadcast: is it being left, and the broadcast's own data channel and chat.
final PlaceEntry liveLuckyHostEntry = PlaceEntry(
  id: 'live',
  feature: 'live',
  data: {
    'ending': _exiting,
    'broadcast': (Map<String, dynamic> frame) => liveSession.sendRoomData(frame),
    'sendChat': (String message, Map<String, dynamic>? userData) => liveSession.sendChatMessage(message, userData: userData),
  },
);

/// The gift animation layers (normal, alpha, svga) over the broadcast.
final LiveOverlay liveGiftOverlay = LiveOverlay(
  id: 'gift',
  order: 10,
  feature: 'gift',
  builder: (context, room) => _gift.draw('overlay'),
);

/// The lucky-gift layers (coins, win banner), above the gift animations and below the win celebration.
final LiveOverlay liveLuckyLayersOverlay = LiveOverlay(
  id: 'gift_lucky_layers',
  order: 80,
  feature: 'lucky',
  builder: (context, room) => _lucky.draw1<bool>('layersOverlay', room.isLive),
);

/// The lucky-gift win celebration, above every other layer.
final LiveOverlay liveLuckyWinOverlay = LiveOverlay(
  id: 'gift_lucky_win',
  order: 90,
  feature: 'lucky',
  builder: (context, room) => _lucky.draw('winOverlay'),
);

/// The running gift total in the broadcast's header.
final LiveHeaderItem liveGiftTotalHeaderItem = LiveHeaderItem(
  id: 'gift_total',
  order: 10,
  feature: 'gift',
  builder: (context, room) => _gift.draw('total'),
);

/// The lucky-gift win line among the chat lines (under the gifts tab).
final PlaceEntry liveLuckyWinnerChatLine = PlaceEntry(
  id: 'lucky_gift_winner',
  feature: 'lucky',
  data: {
    'inGiftsTab': true,
    'builder': (BuildContext context, Map<String, dynamic> data, double fontSize) =>
        _lucky.draw2<Map<String, dynamic>, double>('winnerLine', data, fontSize),
  },
);

/// The gift's session along the broadcast's: entering starts it with the price the stream handed over under `gift_price` (none, nothing is
/// touched), the rest follow the broadcast.
void enterLiveGifts(LiveSceneContext room) => _gift.read<void Function(Object?)>('start')?.call(room.extras['gift_price']);

final LiveSessionListener liveGiftSession = LiveSessionListener(
  id: 'gift',
  feature: 'gift',
  onEnter: enterLiveGifts,
  onExit: _gift.hooks().onExit,
  onMinimize: _gift.hooks().onMinimize,
  onScreenClosed: _gift.hooks().onScreenClosed,
  cleanup: _gift.hooks().cleanup,
);

/// Runs after the gift's own listener (order 0): the gift effects stop first, then the lucky session.
final LiveSessionListener liveLuckySession = LiveSessionListener(
  id: 'lucky',
  feature: 'lucky',
  order: 10,
  onEnter: (room) => _lucky.call('start'),
  onExit: _lucky.hooks().onExit,
  onMinimize: _lucky.hooks().onMinimize,
  onScreenClosed: _lucky.hooks().onScreenClosed,
  endSession: () => _lucky.end('endSession'),
  cleanup: _lucky.hooks().cleanup,
);

/// One wire type of the gifts (or the add-on): the broadcast drops it while it is being left and drops it when a member published it; the rest
/// is the feature's handler for that type.
LiveWireHandler _wire(String type, String feature, SessionPlace session) => LiveWireHandler(
      id: type,
      feature: feature,
      handle: (message) {
        if (_exiting()) return;
        if (!message.fromServer && !(_senderMayTell[type]?.call(message) ?? false)) return;
        // the lucky gifts decide whether they take a win result from a member (the server can tell them not to) and keep what the server says
        final admit = session.read<bool Function(String, bool, Map<String, dynamic>)>('admit');
        if (admit != null && !admit(type, message.fromServer, message.data)) return;
        session.deliver(type, message.data);
      },
    );

/// The four lucky-gift frames the sending client still publishes (the server does not) are honoured from a member only when the frame names its
/// sender (`senderId`) and that is the identity the room proved for the publisher: a member speaks for himself and for nobody else, and a frame
/// that names nobody is refused. The winner banner must also be a win the sender would announce (50 times or more). `win.lucky.gift.event` and
/// every normal-gift frame stay the server's alone.
bool _namesItsPublisher(LiveMessage m) => m.senderId != null && m.data['senderId']?.toString() == m.senderId;

final Map<String, bool Function(LiveMessage)> _senderMayTell = {
  'showLuckyGiftAnimation': _namesItsPublisher,
  'endLuckyGiftforReciver': _namesItsPublisher,
  'lucky_gift_winner': (m) => _namesItsPublisher(m) && (int.tryParse('${m.data['winTimes']}') ?? 0) >= 50,
  'play_lucky_gift_winner_sound': _namesItsPublisher,
};

final List<LiveWireHandler> liveGiftWireHandlers = [for (final t in liveGiftWireTypes) _wire(t, 'gift', _gift)];
final List<LiveWireHandler> liveLuckyWireHandlers = [for (final t in liveLuckyWireTypes) _wire(t, 'lucky', _lucky)];

/// Fills the gifts' places and the broadcast's slots the gifts fill. Registering again replaces the same ids.
void registerLiveGiftPlaces() {
  Places.register('gift.host', liveGiftHostEntry);
  Places.register('lucky_gift.host', liveLuckyHostEntry);
  liveOverlays
    ..register(liveGiftOverlay)
    ..register(liveLuckyLayersOverlay)
    ..register(liveLuckyWinOverlay);
  liveHeaderItems.register(liveGiftTotalHeaderItem);
  Places.register(liveChatLinesPlace, liveLuckyWinnerChatLine);
  liveSessionListeners
    ..register(liveGiftSession)
    ..register(liveLuckySession);
  liveGiftWireHandlers.forEach(liveWireHandlers.register);
  liveLuckyWireHandlers.forEach(liveWireHandlers.register);
}
