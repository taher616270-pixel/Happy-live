import 'dart:async';

import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// The room screen's places, open to every feature that shows something in a
/// room (gifts, lucky box, live, music, VIP…). The room draws them; it never
/// names who filled them. The types here are neutral on purpose: a feature
/// registering in a room place must not need anything from the room feature.

/// What a feature drawing in a room needs to know about it.
class RoomSceneContext {
  const RoomSceneContext({
    required this.roomId,
    required this.ownerId,
    required this.isHost,
    this.isLive = false,
    this.extras = const {},
  });

  final String roomId;
  final String ownerId;

  /// The signed-in user owns (hosts) this room.
  final bool isHost;

  /// The video (live) presentation rather than the audio one.
  final bool isLive;

  /// Opaque extras the room hands to whoever draws in it (a price, a mode…),
  /// by key; the base never reads them. Empty when the room has none.
  final Map<String, Object?> extras;
}

/// One realtime (RTM) message of a room as the room received it: its [type]
/// and the decoded body, never the room's own message classes.
class RoomMessage {
  const RoomMessage({
    required this.type,
    required this.data,
    this.senderId,
    this.fromServer = false,
  });

  final String type;
  final Map<String, dynamic> data;

  /// The identity the room authenticated for the publisher (the plain user id); null for a frame the server API published.
  final String? senderId;

  /// Published by the backend, not by a member of the room.
  final bool fromServer;
}

typedef RoomSceneBuilder = Widget Function(
    BuildContext context, RoomSceneContext room);

/// A layer drawn over the room (gift animations, the music player, a win
/// banner).
class RoomOverlay implements SlotEntry {
  const RoomOverlay({
    required this.id,
    required this.order,
    required this.builder,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final RoomSceneBuilder builder;
}

/// Where a room tool goes: the column of bar tools beside the room, a row of
/// the tools sheet, a floating icon in the live stream's side column, or
/// [bottomBar]: the audio room's own bottom row (the gift button), which the
/// live stream draws for itself and never reads from here.
enum RoomToolPlacement { bar, sheet, floating, bottomBar }

/// The [RoomSceneContext.extras] key under which the audio room hands a
/// [bottomBar] tool the `GiftTransport` of the room it is drawn in.
const String roomGiftTransportExtra = 'gift_transport';

/// A button in the room's bottom bar or tools sheet (gift, music, games…).
class RoomTool implements SlotEntry {
  const RoomTool({
    required this.id,
    required this.order,
    required this.builder,
    this.feature,
    this.placement = RoomToolPlacement.bar,
    this.needsEngine = false,
    this.visibleWhen,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final RoomToolPlacement placement;
  final RoomSceneBuilder builder;

  /// True for a tool that works only with the audio connection (music); the tools sheet draws it off and says why while the engine is down.
  final bool needsEngine;

  /// Whether the viewer has this tool now (the host's tools, a seat's tool): the tools sheet leaves a tool that says no out of its grid, so no empty cell is left in it. Null: always.
  final bool Function(BuildContext context, RoomSceneContext room)? visibleWhen;
}

/// Extra content in the room header (gift totals, VIP, ranking).
class RoomHeaderItem implements SlotEntry {
  const RoomHeaderItem({
    required this.id,
    required this.order,
    required this.builder,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final RoomSceneBuilder builder;
}

/// Handles one room message type ([id] is the type, e.g. `gift`).
class RoomMessageHandler implements SlotEntry {
  const RoomMessageHandler({
    required this.id,
    required this.handle,
    this.feature,
    this.order = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// [context] is the room screen's, when it is still mounted.
  final void Function(RoomMessage message, BuildContext? context) handle;
}

/// Who may publish a frame of a type for the room to obey it. A type with no entry is anyone's (a member's own cosmetic frame).
///  - [server]: the backend's alone (a frame that removes a person or changes what the room shows; the backend publishes it after it checked the power);
///  - [owner]: the backend or the owner of the room;
///  - [moderator]: the backend, the owner, or an admin the server named.
/// Every member can publish data, so the room drops a frame whose publisher is not allowed before its handler sees it.
enum FrameSource { server, owner, moderator }

/// The [FrameSource] a feature names in its place entry (`server`, `owner`, `moderator`); anything else is anyone's.
FrameSource? _frameSourceOf(String? name) {
  for (final s in FrameSource.values) {
    if (s.name == name) return s;
  }
  return null;
}

/// Handles one realtime message type as the room's wire carries it (the
/// `message` name inside the frame, e.g. `live_tap_pulse`). Unlike
/// [RoomMessageHandler], whose id is a name features use among themselves, a
/// wire handler is reached by whatever a room member publishes, so it must
/// check its own payload. The room hands it only the types it does not
/// handle itself.
class RoomWireHandler implements SlotEntry {
  const RoomWireHandler({
    required this.id,
    required this.handle,
    this.feature,
    this.order = 0,
    this.source,
  });

  /// Who may publish this type (null: anyone); the room drops a frame from anybody else before [handle].
  final FrameSource? source;

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final void Function(RoomMessage message) handle;
}

/// Draws one room message type as a line of the room's chat list (a gift
/// line, a lucky-gift win). Null: the room skips the line.
class RoomChatLine implements SlotEntry {
  const RoomChatLine({
    required this.id,
    required this.builder,
    this.feature,
    this.order = 0,
    this.inGiftsTab = false,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// The room's chat tabs file this line under the gifts tab, not under the chat tab.
  final bool inGiftsTab;
  final Widget? Function(
      BuildContext context, RoomMessage message, double fontSize) builder;
}

/// The room session as a feature sees it: set up on entering, let go on
/// leaving, and a full cleanup when the room is torn down.
class RoomSessionListener implements SlotEntry {
  const RoomSessionListener({
    required this.id,
    this.onEnter,
    this.onExit,
    this.onMinimize,
    this.onScreenClosed,
    this.endSession,
    this.onLeaveForGood,
    this.cleanup,
    this.feature,
    this.order = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final void Function(RoomSceneContext room)? onEnter;
  final void Function()? onExit;

  /// The room is minimized to the floating window and stays alive: stop what
  /// plays in it (gift effects) so it does not keep replaying while hidden.
  final void Function()? onMinimize;

  /// The room screen is closed (left, switched or minimized): drop what only
  /// the on-screen room holds (gift effects, a pending win). Runs before the
  /// screen is gone; [onExit] is the room being left, this is the screen.
  final void Function()? onScreenClosed;

  /// The network-bound end of the feature's session in the room (the lucky-gift
  /// session). [runRoomSessionEnds] waits for it while the room is left; a room
  /// switch starts it without waiting so it does not delay the next room.
  final FutureOr<void> Function()? endSession;

  /// The room is left for good (not switched to another): stop what plays on
  /// its own (the music player). [runRoomLeaveForGood] waits for it.
  final FutureOr<void> Function()? onLeaveForGood;
  /// May be async: [runRoomSessionCleanups] waits for it.
  final FutureOr<void> Function()? cleanup;
}

/// Talking into the room the viewer is in, audio or live, without knowing
/// which kit holds it: a chat line, a local system line, or a room-data
/// broadcast every member receives. The room feature provides it (and routes
/// to the audio or the live session itself); outside a room build nothing is
/// sent.
abstract interface class RoomChannel {
  /// Sends [message] (a chat line type such as `lucky_gift_winner`, or text)
  /// into the current room's chat.
  void sendChat(String message, {Map<String, dynamic>? userData});

  /// Shows a line only this viewer sees in the room chat.
  void showSystemLine(String text);

  /// Broadcasts [data] to everyone in the current room (the room's
  /// `sendRoomData`).
  void sendRoomData(Map<String, dynamic> data);
}

class _NoRoom implements RoomChannel {
  const _NoRoom();

  @override
  void sendChat(String message, {Map<String, dynamic>? userData}) {}

  @override
  void showSystemLine(String text) {}

  @override
  void sendRoomData(Map<String, dynamic> data) {}
}

abstract final class RoomChannels {
  const RoomChannels._();

  static const RoomChannel none = _NoRoom();

  static RoomChannel _current = none;

  static bool get available => !identical(_current, none);

  static RoomChannel get current => _current;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(RoomChannel channel) => _current = channel;

  static void clear() => _current = none;
}

/// The audio room's seats as the room lays them out: [rows] hold the seat
/// numbers row by row, [seatSize] is one seat's side.
class RoomSeatGrid {
  const RoomSeatGrid({required this.rows, required this.seatSize});

  final List<List<int>> rows;
  final double seatSize;
}

/// Something drawn over the audio room's seats (the hearts between a couple
/// that sit side by side). The room hands it the seat grid and never names who
/// fills it; the builder returns a `Positioned` for the room's stack.
class RoomSeatDecoration implements SlotEntry {
  const RoomSeatDecoration({
    required this.id,
    required this.builder,
    this.feature,
    this.order = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final Widget Function(BuildContext context, RoomSeatGrid grid) builder;
}

/// A feature that fills its own state from the room-entry response (the couples'
/// seat pairs). The room hands it the response's map and never reads the keys.
class RoomEnterListener implements SlotEntry {
  const RoomEnterListener({
    required this.id,
    required this.onEntered,
    this.feature,
    this.order = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final void Function(Map<String, dynamic> enterPayload) onEntered;
}

/// A mic seat of the room the viewer is in changed: somebody sat on it or left it (the viewer or anyone else).
class RoomSeatChangeListener implements SlotEntry {
  const RoomSeatChangeListener({required this.id, required this.onChange, this.feature, this.order = 0});

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// [roomId] the room, [index] the seat, [before] who sat there before (null: empty), [now] who sits there now (null: empty).
  final void Function(String roomId, int index, String? before, String? now) onChange;
}

/// A chat text the viewer typed and the room sent. Not messages received from others, not gifts or effects.
class RoomOutgoingMessageListener implements SlotEntry {
  const RoomOutgoingMessageListener({required this.id, required this.onSent, this.feature, this.order = 0});

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// [roomId] the room, [text] the text exactly as it was sent.
  final void Function(String roomId, String text) onSent;
}

/// A mode of the room a feature outside it brings (it imports nothing of the room). The owner or an admin picks it from the room's
/// mode cards; while it runs in a room, the room draws [view] under the owner's seat and the mode's own seats (1 to `seats`), then
/// the other seats as they are. The room's seat layout (`rooms.mode`) does not change.
class RoomSceneMode implements SlotEntry {
  const RoomSceneMode({
    required this.id,
    required this.name,
    required this.available,
    required this.pick,
    required this.stop,
    required this.current,
    required this.view,
    this.image,
    this.feature,
    this.order = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// The name on its card, and its picture (a URL; null: an icon).
  final String Function() name;
  final String? image;

  /// Whether the mode can run in room [roomId]: false shows no card.
  final bool Function(String roomId) available;

  /// Starts it in room [roomId] (the feature shows its own choices and saves them); null when the person gave up.
  final Future<Map<String, Object?>?> Function(BuildContext context, String roomId) pick;

  /// Stops it in room [roomId].
  final Future<bool> Function(String roomId) stop;

  /// What runs now, for everybody in the room: `{room_id, seats, ...}` (`seats`: how many seats after the owner's are the mode's), or
  /// null when it does not run. The room reads `room_id` and `seats` only.
  final ValueListenable<Map<String, Object?>?> current;

  /// What the mode shows in the room, told `{roomId, seats}`.
  final Widget Function(BuildContext context, Map<String, Object?> scene) view;
}

/// The scene places by key, for features that are not the room's addons (they import nothing of the room): each entry keeps plain
/// values under documented names, and the room turns them into its own entries when it reads a registry below.
///
///   room.scene.overlay      builder: Widget Function(BuildContext, Map scene)
///   room.scene.tool         builder (same), placement: 'bar' | 'sheet' | 'floating' | 'bottomBar'
///   room.scene.header       builder (same)
///   room.scene.message      handle: void Function(Map message, BuildContext? context)
///   room.scene.wire         handle: void Function(Map message)
///   room.scene.chat_line    builder: Widget? Function(BuildContext, Map message, double fontSize), inGiftsTab: bool
///   room.scene.session      onEnter(Map scene), onExit, onMinimize, onScreenClosed, endSession, onLeaveForGood, cleanup
///   room.scene.entered      onEntered: void Function(Map enterPayload)
///   room.scene.seat         builder: Widget Function(BuildContext, Map grid)   grid: {rows, seatSize}
///   room.scene.seat_change  onChange: void Function(String roomId, int index, String? before, String? now)   before/now: who sat / sits (null: empty)
///   room.scene.outgoing_message  onSent: void Function(String roomId, String text)   a text the viewer sent, as it was sent
///   room.scene.mode         name: String Function(), image: String?, available: bool Function(String roomId),
///                           pick: Future<Map?> Function(BuildContext, String roomId), stop: Future<bool> Function(String roomId),
///                           current: ValueListenable<Map?> {room_id, seats}, view: Widget Function(BuildContext, Map scene {roomId, seats})
///   room.channel            sendChat(String, Map?), showSystemLine(String), sendRoomData(Map), available: bool Function()
///
/// A scene map is `{roomId, ownerId, isHost, isLive, extras}`; a message map is `{type, data, senderId}`.
Map<String, Object?> _sceneMap(RoomSceneContext r) =>
    {'roomId': r.roomId, 'ownerId': r.ownerId, 'isHost': r.isHost, 'isLive': r.isLive, 'extras': r.extras};

Map<String, Object?> _messageMap(RoomMessage m) =>
    {'type': m.type, 'data': m.data, 'senderId': m.senderId, 'fromServer': m.fromServer};

class _WithPlaces<T extends SlotEntry> extends SlotRegistry<T> {
  _WithPlaces(super.name, this._key, this._adapt);

  final String _key;
  final T Function(PlaceEntry entry) _adapt;

  @override
  List<T> visible({int? appBuild}) {
    final merged = [
      ...super.visible(appBuild: appBuild),
      ...Places.entries(_key, appBuild: appBuild).map(_adapt),
    ]..sort((a, b) {
        final byOrder = a.order.compareTo(b.order);
        return byOrder != 0 ? byOrder : a.id.compareTo(b.id);
      });
    return List.unmodifiable(merged);
  }

  @override
  List<T> get all => List.unmodifiable([...super.all, ...Places.entries(_key).map(_adapt)]);

  @override
  void clear() {
    super.clear();
    Places.clearPlace(_key);
  }
}

RoomSceneBuilder _builderOf(PlaceEntry e) {
  final fn = e.get<Widget Function(BuildContext, Map<String, Object?>)>('builder')!;
  return (context, room) => fn(context, _sceneMap(room));
}

RoomToolPlacement _placementOf(PlaceEntry e) => switch (e.data['placement']) {
      'sheet' => RoomToolPlacement.sheet,
      'floating' => RoomToolPlacement.floating,
      'bottomBar' => RoomToolPlacement.bottomBar,
      _ => RoomToolPlacement.bar,
    };

final SlotRegistry<RoomSeatDecoration> roomSeatDecorations = _WithPlaces<RoomSeatDecoration>(
  'room.seat_decoration',
  'room.scene.seat',
  (e) {
    final fn = e.get<Widget Function(BuildContext, Map<String, Object?>)>('builder')!;
    return RoomSeatDecoration(
      id: e.id,
      feature: e.feature,
      order: e.order,
      builder: (context, grid) => fn(context, {'rows': grid.rows, 'seatSize': grid.seatSize}),
    );
  },
);
final SlotRegistry<RoomEnterListener> roomEnterListeners = _WithPlaces<RoomEnterListener>(
  'room.entered',
  'room.scene.entered',
  (e) => RoomEnterListener(
    id: e.id,
    feature: e.feature,
    order: e.order,
    onEntered: e.get<void Function(Map<String, dynamic>)>('onEntered')!,
  ),
);

/// Hands the room-entry response to every listener. A failing listener never
/// stops the room from entering or the others from running.
void notifyRoomEntered(Map<String, dynamic> enterPayload) {
  for (final l in roomEnterListeners.visible()) {
    try {
      l.onEntered(enterPayload);
    } catch (error, stack) {
      debugPrint('RoomEntered: ${l.id} failed: $error');
      debugPrintStack(stackTrace: stack, maxFrames: 5);
    }
  }
}

final SlotRegistry<RoomSeatChangeListener> roomSeatChangeListeners = _WithPlaces<RoomSeatChangeListener>(
  'room.seat_change',
  'room.scene.seat_change',
  (e) => RoomSeatChangeListener(
    id: e.id,
    feature: e.feature,
    order: e.order,
    onChange: e.get<void Function(String, int, String?, String?)>('onChange')!,
  ),
);

/// Tells every listener about each seat of room [roomId] whose occupant differs between [before] and [now] ([seat index: user id], occupied
/// seats only), in seat order. A failing listener never stops the room or the other listeners.
void notifyRoomSeatChanges(String roomId, Map<int, String> before, Map<int, String> now) {
  final listeners = roomSeatChangeListeners.visible();
  if (listeners.isEmpty) return;
  final seats = {...before.keys, ...now.keys}.toList()..sort();
  for (final index in seats) {
    final was = before[index];
    final next = now[index];
    if (was == next) continue;
    for (final l in listeners) {
      try {
        l.onChange(roomId, index, was, next);
      } catch (error, stack) {
        debugPrint('RoomSeatChange: ${l.id} failed: $error');
        debugPrintStack(stackTrace: stack, maxFrames: 5);
      }
    }
  }
}

final SlotRegistry<RoomOutgoingMessageListener> roomOutgoingMessageListeners = _WithPlaces<RoomOutgoingMessageListener>(
  'room.outgoing_message',
  'room.scene.outgoing_message',
  (e) => RoomOutgoingMessageListener(
    id: e.id,
    feature: e.feature,
    order: e.order,
    onSent: e.get<void Function(String, String)>('onSent')!,
  ),
);

/// Tells every listener that the viewer's [text] was sent in room [roomId]. A failing listener never stops the send or the other listeners.
void notifyRoomOutgoingMessage(String roomId, String text) {
  for (final l in roomOutgoingMessageListeners.visible()) {
    try {
      l.onSent(roomId, text);
    } catch (error, stack) {
      debugPrint('RoomOutgoingMessage: ${l.id} failed: $error');
      debugPrintStack(stackTrace: stack, maxFrames: 5);
    }
  }
}

final SlotRegistry<RoomSceneMode> roomSceneModes = _WithPlaces<RoomSceneMode>(
  'room.mode',
  'room.scene.mode',
  (e) => RoomSceneMode(
    id: e.id,
    feature: e.feature,
    order: e.order,
    name: e.get<String Function()>('name')!,
    image: e.get<String>('image'),
    available: e.get<bool Function(String)>('available')!,
    pick: e.get<Future<Map<String, Object?>?> Function(BuildContext, String)>('pick')!,
    stop: e.get<Future<bool> Function(String)>('stop')!,
    current: e.get<ValueListenable<Map<String, Object?>?>>('current')!,
    view: e.get<Widget Function(BuildContext, Map<String, Object?>)>('view')!,
  ),
);

/// The scene mode running in room [roomId] now and how many seats after the owner's are its own, or null when none runs there.
({RoomSceneMode mode, int seats})? runningSceneMode(String roomId) {
  for (final mode in roomSceneModes.visible()) {
    final now = mode.current.value;
    if (now == null || now['room_id']?.toString() != roomId) continue;
    final seats = now['seats'];
    if (seats is int && seats > 0) return (mode: mode, seats: seats);
  }
  return null;
}

final SlotRegistry<RoomOverlay> roomOverlays = _WithPlaces<RoomOverlay>(
  'room.overlay',
  'room.scene.overlay',
  (e) => RoomOverlay(id: e.id, order: e.order, feature: e.feature, builder: _builderOf(e)),
);
final SlotRegistry<RoomTool> roomTools = _WithPlaces<RoomTool>(
  'room.tool',
  'room.scene.tool',
  (e) => RoomTool(id: e.id, order: e.order, feature: e.feature, placement: _placementOf(e), builder: _builderOf(e)),
);
final SlotRegistry<RoomHeaderItem> roomHeaderItems = _WithPlaces<RoomHeaderItem>(
  'room.header',
  'room.scene.header',
  (e) => RoomHeaderItem(id: e.id, order: e.order, feature: e.feature, builder: _builderOf(e)),
);
final SlotRegistry<RoomMessageHandler> roomMessageHandlers = _WithPlaces<RoomMessageHandler>(
  'room.message',
  'room.scene.message',
  (e) {
    final fn = e.get<void Function(Map<String, Object?>, BuildContext?)>('handle')!;
    return RoomMessageHandler(
        id: e.id, order: e.order, feature: e.feature, handle: (m, context) => fn(_messageMap(m), context));
  },
);
final SlotRegistry<RoomWireHandler> roomWireHandlers = _WithPlaces<RoomWireHandler>(
  'room.wire',
  'room.scene.wire',
  (e) {
    final fn = e.get<void Function(Map<String, Object?>)>('handle')!;
    return RoomWireHandler(id: e.id, order: e.order, feature: e.feature, handle: (m) => fn(_messageMap(m)), source: _frameSourceOf(e.get<String>('source')));
  },
);
final SlotRegistry<RoomChatLine> roomChatLines = _WithPlaces<RoomChatLine>(
  'room.chat_line',
  'room.scene.chat_line',
  (e) {
    final fn = e.get<Widget? Function(BuildContext, Map<String, Object?>, double)>('builder')!;
    return RoomChatLine(
      id: e.id,
      order: e.order,
      feature: e.feature,
      inGiftsTab: e.data['inGiftsTab'] == true,
      builder: (context, m, size) => fn(context, _messageMap(m), size),
    );
  },
);
final SlotRegistry<RoomSessionListener> roomSessionListeners = _WithPlaces<RoomSessionListener>(
  'room.session',
  'room.scene.session',
  (e) {
    final enter = e.get<void Function(Map<String, Object?>)>('onEnter');
    return RoomSessionListener(
      id: e.id,
      order: e.order,
      feature: e.feature,
      onEnter: enter == null ? null : (room) => enter(_sceneMap(room)),
      onExit: e.get<void Function()>('onExit'),
      onMinimize: e.get<void Function()>('onMinimize'),
      onScreenClosed: e.get<void Function()>('onScreenClosed'),
      endSession: e.get<FutureOr<void> Function()>('endSession'),
      onLeaveForGood: e.get<FutureOr<void> Function()>('onLeaveForGood'),
      cleanup: e.get<FutureOr<void> Function()>('cleanup'),
    );
  },
);

/// Hands [message] to the handler of its type. False when nobody handles it
/// (the feature is not installed or is closed) or the handler failed; a
/// failure is reported, never thrown, so one bad message cannot stop the
/// room's message loop.
bool dispatchRoomMessage(RoomMessage message, BuildContext? context,
    {int? appBuild}) {
  for (final h in roomMessageHandlers.visible(appBuild: appBuild)) {
    if (h.id != message.type) continue;
    try {
      h.handle(message, context);
      return true;
    } catch (error, stack) {
      _report(error, stack, 'handling room message "${message.type}"');
      return false;
    }
  }
  return false;
}

/// Hands a wire [message] the room does not handle itself to the feature that
/// registered its type. False when nobody did or the handler failed (reported).
bool dispatchRoomWire(RoomMessage message, {int? appBuild}) {
  for (final h in roomWireHandlers.visible(appBuild: appBuild)) {
    if (h.id != message.type) continue;
    try {
      h.handle(message);
      return true;
    } catch (error, stack) {
      _report(error, stack, 'handling room wire message "${message.type}"');
      return false;
    }
  }
  return false;
}

/// The wire types of the chat lines the room files under its gifts tab. A tab filter asks this ONCE before it
/// walks the messages, not once per message.
Set<String> giftChatLineIds({int? appBuild}) => {
      for (final l in roomChatLines.visible(appBuild: appBuild))
        if (l.inGiftsTab) l.id,
    };

/// The chat line for [message], or null when no feature draws its type.
Widget? roomChatLineFor(
    BuildContext context, RoomMessage message, double fontSize,
    {int? appBuild}) {
  for (final l in roomChatLines.visible(appBuild: appBuild)) {
    if (l.id == message.type) return l.builder(context, message, fontSize);
  }
  return null;
}

/// Runs every open feature's hook for one session moment; a hook that throws
/// is reported and the others still run (one feature must never keep the
/// room from being left or cleaned).
void runRoomSessionListeners(void Function(RoomSessionListener hook) call,
    {int? appBuild}) {
  for (final h in roomSessionListeners.visible(appBuild: appBuild)) {
    try {
      call(h);
    } catch (error, stack) {
      _report(error, stack, 'running the "${h.id}" room session hook');
    }
  }
}

/// Runs every open feature's `cleanup` one after the other and waits for each
/// (an async cleanup finishes before the next starts and before this returns).
/// A hook that throws is reported and the others still run.
Future<void> runRoomSessionCleanups({int? appBuild}) async {
  for (final h in roomSessionListeners.visible(appBuild: appBuild)) {
    final cleanup = h.cleanup;
    if (cleanup == null) continue;
    try {
      await cleanup();
    } catch (error, stack) {
      _report(error, stack, 'running the "${h.id}" room cleanup');
    }
  }
}

/// Runs every open feature's `endSession` one after the other and waits for
/// each. A hook that throws is reported and the others still run.
Future<void> runRoomSessionEnds({int? appBuild}) async {
  for (final h in roomSessionListeners.visible(appBuild: appBuild)) {
    final end = h.endSession;
    if (end == null) continue;
    try {
      await end();
    } catch (error, stack) {
      _report(error, stack, 'ending the "${h.id}" room session');
    }
  }
}

/// Runs every open feature's `onLeaveForGood`, waiting for each; one that
/// throws is reported and the others still run.
Future<void> runRoomLeaveForGood({int? appBuild}) async {
  for (final h in roomSessionListeners.visible(appBuild: appBuild)) {
    final leave = h.onLeaveForGood;
    if (leave == null) continue;
    try {
      await leave();
    } catch (error, stack) {
      _report(error, stack, 'running the "${h.id}" leave-for-good hook');
    }
  }
}

void _report(Object error, StackTrace stack, String what) {
  FlutterError.reportError(FlutterErrorDetails(
    exception: error,
    stack: stack,
    library: 'room scene',
    context: ErrorDescription('while $what'),
  ));
}
