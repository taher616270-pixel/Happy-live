import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// The room screen's places, open to every feature that shows something in a
/// room (gifts, lucky box, live, music, VIP…). The room draws them; it never
/// names who filled them. The types here are neutral on purpose: a feature
/// registering in a room place must not need anything from the room feature.

/// What a feature drawing in a room needs to know about it.
class LiveSceneContext {
  const LiveSceneContext({
    required this.streamId,
    required this.ownerId,
    required this.isHost,
    this.isLive = false,
    this.extras = const {},
  });

  final String streamId;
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
class LiveMessage {
  const LiveMessage({
    required this.type,
    required this.data,
    this.senderId,
    this.fromServer = false,
  });

  final String type;
  final Map<String, dynamic> data;

  /// The user id the room authenticated for the publisher (never the one the
  /// frame writes about itself); null for a server frame.
  final String? senderId;

  /// Published by the server API, not by a room member.
  final bool fromServer;
}

typedef LiveSceneBuilder = Widget Function(
    BuildContext context, LiveSceneContext room);

/// A layer drawn over the room (gift animations, the music player, a win
/// banner).
class LiveOverlay implements SlotEntry {
  const LiveOverlay({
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
  final LiveSceneBuilder builder;
}

/// Where a room tool goes: the column of bar tools beside the room, a row of
/// the tools sheet, a floating icon in the live stream's side column, or
/// [bottomBar]: the audio room's own bottom row (the gift button), which the
/// live stream draws for itself and never reads from here.
enum LiveToolPlacement { bar, sheet, floating }

/// A button in the room's bottom bar or tools sheet (gift, music, games…).
class LiveStageTool implements SlotEntry {
  const LiveStageTool({
    required this.id,
    required this.order,
    required this.builder,
    this.feature,
    this.placement = LiveToolPlacement.bar,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final LiveToolPlacement placement;
  final LiveSceneBuilder builder;
}

/// Extra content in the room header (gift totals, VIP, ranking).
class LiveHeaderItem implements SlotEntry {
  const LiveHeaderItem({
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
  final LiveSceneBuilder builder;
}

/// Handles one room message type ([id] is the type, e.g. `gift`).
class LiveMessageHandler implements SlotEntry {
  const LiveMessageHandler({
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
  final void Function(LiveMessage message, BuildContext? context) handle;
}

/// Handles one realtime message type as the room's wire carries it (the
/// `message` name inside the frame, e.g. `live_tap_pulse`). Unlike
/// [LiveMessageHandler], whose id is a name features use among themselves, a
/// wire handler is reached by whatever a room member publishes, so it must
/// check its own payload. The room hands it only the types it does not
/// handle itself.
class LiveWireHandler implements SlotEntry {
  const LiveWireHandler({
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

  final void Function(LiveMessage message) handle;
}

/// Draws one room message type as a line of the room's chat list (a gift
/// line, a lucky-gift win). Null: the room skips the line.
class LiveChatLine implements SlotEntry {
  const LiveChatLine({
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
      BuildContext context, LiveMessage message, double fontSize) builder;
}

/// The room session as a feature sees it: set up on entering, let go on
/// leaving, and a full cleanup when the room is torn down.
class LiveSessionListener implements SlotEntry {
  const LiveSessionListener({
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
  final void Function(LiveSceneContext room)? onEnter;
  final void Function()? onExit;

  /// The room is minimized to the floating window and stays alive: stop what
  /// plays in it (gift effects) so it does not keep replaying while hidden.
  final void Function()? onMinimize;

  /// The room screen is closed (left, switched or minimized): drop what only
  /// the on-screen room holds (gift effects, a pending win). Runs before the
  /// screen is gone; [onExit] is the room being left, this is the screen.
  final void Function()? onScreenClosed;

  /// The network-bound end of the feature's session in the room (the lucky-gift
  /// session). [runLiveSessionEnds] waits for it while the room is left; a room
  /// switch starts it without waiting so it does not delay the next room.
  final FutureOr<void> Function()? endSession;

  /// The room is left for good (not switched to another): stop what plays on
  /// its own (the music player). [runLiveLeaveForGood] waits for it.
  final FutureOr<void> Function()? onLeaveForGood;
  /// May be async: [runLiveSessionCleanups] waits for it.
  final FutureOr<void> Function()? cleanup;
}

final SlotRegistry<LiveOverlay> liveOverlays =
    SlotRegistry<LiveOverlay>('live.overlay');
final SlotRegistry<LiveStageTool> liveTools = SlotRegistry<LiveStageTool>('live.tool');
final SlotRegistry<LiveHeaderItem> liveHeaderItems =
    SlotRegistry<LiveHeaderItem>('live.header');
final SlotRegistry<LiveMessageHandler> liveMessageHandlers =
    SlotRegistry<LiveMessageHandler>('live.message');
final SlotRegistry<LiveWireHandler> liveWireHandlers =
    SlotRegistry<LiveWireHandler>('live.wire');
final SlotRegistry<LiveChatLine> liveChatLines =
    SlotRegistry<LiveChatLine>('live.chat_line');
final SlotRegistry<LiveSessionListener> liveSessionListeners =
    SlotRegistry<LiveSessionListener>('live.session');

/// Hands [message] to the handler of its type. False when nobody handles it
/// (the feature is not installed or is closed) or the handler failed; a
/// failure is reported, never thrown, so one bad message cannot stop the
/// room's message loop.
bool dispatchLiveMessage(LiveMessage message, BuildContext? context,
    {int? appBuild}) {
  for (final h in liveMessageHandlers.visible(appBuild: appBuild)) {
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
bool dispatchLiveWire(LiveMessage message, {int? appBuild}) {
  for (final h in liveWireHandlers.visible(appBuild: appBuild)) {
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

/// The place other features fill with the chat lines of the broadcast, by
/// key (they never import the live feature): each entry has `id` = the message
/// type, `builder` = `Widget? Function(BuildContext, Map<String, dynamic> data,
/// double fontSize)` (null = skip the line) and `inGiftsTab` = bool.
const String liveChatLinesPlace = 'live.chat_lines';

/// The place other features fill with a button of the broadcast's bottom bar, by key (they never import the live feature): each entry has `id` and
/// `builder` = `Widget Function(BuildContext)`. The bar draws them for the viewer and for the stage alike.
const String liveControlButtonsPlace = 'live.control_buttons';

/// The wire types of the chat lines the broadcast files under its gifts tab,
/// from the add-ons' [liveChatLines] and from [liveChatLinesPlace]. A tab filter
/// asks this ONCE before it walks the messages, not once per message.
Set<String> giftChatLineIds({int? appBuild}) => {
      for (final l in liveChatLines.visible(appBuild: appBuild))
        if (l.inGiftsTab) l.id,
      for (final e in Places.entries(liveChatLinesPlace, appBuild: appBuild))
        if (e.get<bool>('inGiftsTab') ?? false) e.id,
    };

/// Whether some open feature draws a chat line whose type starts with [prefix].
bool hasLiveChatLineWithPrefix(String prefix, {int? appBuild}) =>
    liveChatLines
        .visible(appBuild: appBuild)
        .any((l) => l.id.startsWith(prefix)) ||
    Places.entries(liveChatLinesPlace, appBuild: appBuild)
        .any((e) => e.id.startsWith(prefix));

/// The chat line for [message], or null when no feature draws its type.
Widget? liveChatLineFor(
    BuildContext context, LiveMessage message, double fontSize,
    {int? appBuild}) {
  for (final l in liveChatLines.visible(appBuild: appBuild)) {
    if (l.id == message.type) return l.builder(context, message, fontSize);
  }
  for (final e in Places.entries(liveChatLinesPlace, appBuild: appBuild)) {
    if (e.id != message.type) continue;
    final build = e.get<
        Widget? Function(
            BuildContext, Map<String, dynamic>, double)>('builder');
    if (build != null) return build(context, message.data, fontSize);
  }
  return null;
}

/// Runs every open feature's hook for one session moment; a hook that throws
/// is reported and the others still run (one feature must never keep the
/// room from being left or cleaned).
void runLiveSessionListeners(void Function(LiveSessionListener hook) call,
    {int? appBuild}) {
  for (final h in liveSessionListeners.visible(appBuild: appBuild)) {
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
Future<void> runLiveSessionCleanups({int? appBuild}) async {
  for (final h in liveSessionListeners.visible(appBuild: appBuild)) {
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
Future<void> runLiveSessionEnds({int? appBuild}) async {
  for (final h in liveSessionListeners.visible(appBuild: appBuild)) {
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
Future<void> runLiveLeaveForGood({int? appBuild}) async {
  for (final h in liveSessionListeners.visible(appBuild: appBuild)) {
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
    library: 'live scene',
    context: ErrorDescription('while $what'),
  ));
}

/// Whose card is open in the broadcast: the user and the raw "extra profile
/// data" payload the server answered for them (a feature reads its own keys).
class LiveProfileSubject {
  const LiveProfileSubject({required this.userId, this.data = const {}});

  final String userId;
  final Map<String, dynamic> data;
}

/// A row at the end of a user's card in the broadcast (the family the user
/// belongs to). The card draws the visible ones in [order]; a row builds
/// nothing (a shrunk box) when its data says the user has nothing to show.
class LiveProfileRow implements SlotEntry {
  const LiveProfileRow({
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

  final Widget Function(BuildContext context, LiveProfileSubject subject)
      builder;
}

final SlotRegistry<LiveProfileRow> liveProfileRows =
    SlotRegistry<LiveProfileRow>('live.profile_row');
