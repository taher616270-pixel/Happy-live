import 'package:general/src/features/room/room_state_manager.dart';
import 'dart:async';
import 'dart:collection';
import 'dart:convert';
import 'dart:developer';

import 'package:general/src/features/room/engine/room_frame_trust.dart';
import 'package:general/src/features/room/engine/room_session.dart';
import 'package:general/src/features/room/engine/room_wire_keys.dart';
import 'package:general/src/features/room/engine/room_wire_routes.dart';
import 'package:general/src/components/utd_stream/live_session.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/components/utd_stream/system_lines.dart';
import 'package:general/src/core/index.dart';

export 'package:general/src/features/room/engine/room_wire_routes.dart'
    show CategorizedMessage;

/// Processes room data-channel messages in batches aligned to frame boundaries (~16ms).
///
/// Instead of handling each message synchronously on arrival (which can cause
/// frame drops when dozens fire per second), messages are enqueued and
/// processed in bulk once per frame via a periodic timer.
class RoomMessageProcessor {
  final String roomId;
  final String userModelId;
  final bool isHost;
  TickerProvider tickerProvider;
  final Map<String, RoomWireRouteHandler> _routes = {};

  /// Who may publish each type a route claims (see [FrameSource]).
  final Map<String, FrameSource> _sources = {};
  final List<RoomWireRouteHandler> _handlers = [];

  final Queue<_RawMessage> _queue = Queue<_RawMessage>();
  Timer? _batchTimer;
  bool _disposed = false;

  /// Context supplier — set by the screen so handlers can show dialogs.
  BuildContext Function()? contextSupplier;

  /// Where a backend system line (see [systemLineOf]) is shown. Defaults to
  /// the current room's chat list; replaceable so tests can observe it.
  void Function(String text) systemLineSink =
      (text) => RoomChannels.current.showSystemLine(text);

  /// The current room owner's id (null before enter-room lands). Replaceable
  /// so tests don't need the room singletons.
  int? Function() roomOwnerId = currentRoomOwnerId;

  /// `senderUserId` of a system line — the chat lists open no profile for it.
  static const String systemSenderUserId = '-1';

  /// The chat rows THIS client created for system lines, keyed by the row
  /// object itself. The gold system style is decided from here only, never
  /// from anything a row carries: chat rows arrive from any room member
  /// (`UTDChatMessage.fromJson`), so a `userData` flag could be forged.
  static bool isSystemLine(Object? message) =>
      SystemLines.isMarked(message);

  RoomMessageProcessor({
    required this.roomId,
    required this.userModelId,
    required this.isHost,
    required this.tickerProvider,
  }) {
    final wire = RoomWireContext(
      roomId: roomId,
      userModelId: userModelId,
      isHost: isHost,
      tickerProvider: tickerProvider,
    );
    for (final route in roomWireRoutes.visible()) {
      final handler = route.create(wire);
      _handlers.add(handler);
      for (final type in route.types) {
        _routes[type] = handler;
      }
      _sources.addAll(route.sources);
    }
    // Features that are not add-ons of the room fill `room.wire` with
    // `types` (Set<String>) and `handle` (void Function(PlaceMessage,
    // BuildContext?)); the room names none of them.
    for (final entry in Places.entries('room.wire')) {
      final types = entry.get<Set<String>>('types');
      final handle =
          entry.get<void Function(PlaceMessage, BuildContext?)>('handle');
      if (types == null || handle == null) continue;
      final handler = _PlaceWireHandler(handle);
      _handlers.add(handler);
      for (final type in types) {
        _routes.putIfAbsent(type, () => handler);
      }
    }
  }

  void updateTickerProvider(TickerProvider tp) {
    tickerProvider = tp;
    for (final handler in _handlers) {
      handler.updateTickerProvider(tp);
    }
  }

  /// Enqueue a raw command string for batched processing.
  void onMessage(String command) {
    if (_disposed) return;
    _queue.add(_RawMessage(command, fromServer: false, senderIdentity: null));
    _armBatch();
  }

  /// Enqueue a pre-parsed data channel message for batched processing.
  /// Used with the voice engine's data channel — data arrives already as Map<String, dynamic>.
  ///
  /// [senderIdentity] is the kit's `UTDDataFrame.senderIdentity`: the
  /// publishing participant, or null for a frame sent by the server API.
  void onDataMessage(
    Map<String, dynamic> data, {
    required String? senderIdentity,
  }) {
    if (_disposed) return;
    // Re-encode to JSON string so _processBatch can handle it uniformly.
    _queue.add(
      _RawMessage(jsonEncode(data), fromServer: senderIdentity == null, senderIdentity: senderIdentity),
    );
    _armBatch();
  }

  /// Batching, without making the FIRST message pay for it.
  ///
  /// The 50 ms window exists so that dozens of messages a second are handled in
  /// one pass instead of one frame-dropping burst each. But a `Timer.periodic`
  /// created on arrival does not fire until 50 ms LATER, so a message landing
  /// in a quiet room waited the whole window before anything looked at it —
  /// measured at a 53 ms median, every time, with nothing to batch it with.
  ///
  /// That was invisible while the sender drew its own gift locally. It is not
  /// invisible now: the gift animation is drawn from the server's frame, and
  /// this sat squarely between the sender's tap and the gift appearing — about
  /// half of the whole budget, spent waiting for a timer to tick.
  ///
  /// So: drain on the next event-loop turn, and let the periodic timer handle
  /// everything that arrives after. A burst still batches (the turn collects
  /// every message that arrived with it, and the timer is already running); a
  /// lone message no longer waits for a window it is alone in.
  void _armBatch() {
    if (_batchTimer != null) return;

    _batchTimer = Timer.periodic(
      const Duration(milliseconds: 50),
      (_) => _processBatch(),
    );
    Timer.run(_processBatch);
  }

  /// Process all queued messages in one batch (called every ~16ms).
  void _processBatch() {
    if (_disposed) {
      _batchTimer?.cancel();
      _batchTimer = null;
      _queue.clear();
      return;
    }
    if (_queue.isEmpty) {
      _batchTimer?.cancel();
      _batchTimer = null;
      return;
    }

    // Drain the queue into a local list so new arrivals during processing
    // are picked up on the next tick.
    final batch = <_RawMessage>[];
    while (_queue.isNotEmpty) {
      batch.add(_queue.removeFirst());
    }

    final context = contextSupplier?.call();

    for (final raw in batch) {
      try {
        var result = jsonDecode(raw.command) as Map<String, dynamic>;
        if (kDebugMode) log("room-msg =====> $result");

        final systemLine = systemLineOf(
          result,
          fromServer: raw.fromServer,
          roomOwnerId: roomOwnerId(),
        );
        if (systemLine != null) {
          systemLineSink(systemLine);
          continue;
        }

        var content = result[messageContent] as Map<String, dynamic>?;
        if (content == null) {
          // the envelope below is the BACKEND's: a member who publishes `{MessageContent: {...}}` is not the server, so a frame without its own
          // `messageContent` is dropped unless the server published it (else a member could write the charisma of everybody, or show a gift nobody sent)
          if (!raw.fromServer) continue;
          // BACKEND envelope: server-published frames arrive as
          // {Action, MessageContent: <map | json-string>} (RoomDataTrait::
          // pushRoomData). The inner value is either the content map itself
          // or a {messageContent: {...}} wrapper (RoomComments et al). These
          // were silently dropped before — only client-published frames
          // (lowercase messageContent) ever got through.
          var mc = result['MessageContent'];
          if (mc is String && mc.isNotEmpty) {
            try {
              mc = jsonDecode(mc);
            } catch (_) {
              mc = null;
            }
          }
          if (mc is Map<String, dynamic>) {
            if (mc[messageContent] is Map<String, dynamic>) {
              result = mc;
              content = mc[messageContent] as Map<String, dynamic>;
            } else if (mc[message] != null) {
              content = mc;
              result = <String, dynamic>{messageContent: mc};
            }
            // The backend's own `showGifts` frames. There used to be a
            // client-published copy of every gift as well, so this branch threw
            // the server's copy away to stop each gift animating twice; the
            // client no longer publishes one, and the server's frame IS the
            // gift now — for the sender as much as for everyone else.
            if (content != null && content[message] == showGifts) {
              // The server copy is the ONLY frame carrying the per-receiver
              // `receiver_charisma_totals` (server-authoritative cumulative room
              // charisma per receiver). Charisma is render-only: apply those
              // totals to the seat state here. No accumulation/gating — the
              // backend already decided who was credited and the cumulative
              // value.
              RoomServerGiftFrameTap.call(content);

              // Not every server `showGifts` frame is a gift. Three of them
              // carry nothing but charisma totals — the room owner's charisma
              // reset (CharismaResetController), the lucky-gift charisma credit
              // (ProcessLuckyGiftPostJob) and the legacy stream path — and
              // letting those through would animate a phantom gift nobody sent.
              // `frame_id` is stamped by exactly one place, the paid-gift frame
              // in GiftLogService::sendGift, so it is the discriminator: no id,
              // no gift, and the frame stops here as it always did.
              if (content['frame_id'] == null) continue;
            }
          }
        }
        if (content == null) continue;

        final msg = content[message];
        if (msg == null) {
          // A payload reached us with a messageContent map but no 'message'
          // key — almost always a double-wrapped send site. Log instead of
          // dropping silently so the mismatch is diagnosable.
          if (kDebugMode) log("Dropped data message — no 'message' key: $content");
          continue;
        }

        final route = _routes['$msg'];
        if (route == null) {
          // Not one of the types a route claims: a feature may have registered
          // it as a wire handler (the live room's tap hearts and meta edits).
          // a feature's wire handler names who may publish its type too
          final wire = roomWireHandlers.visible().where((h) => h.id == '$msg').firstOrNull;
          if (wire != null && !roomFrameAllowed(wire.source, fromServer: raw.fromServer, senderId: raw.senderIdentity)) continue;
          dispatchRoomWire(RoomMessage(type: '$msg', data: content, senderId: raw.senderIdentity, fromServer: raw.fromServer));
          continue;
        }

        // every member can publish data: a type whose route says who may publish it is dropped when the publisher is not that
        if (!roomFrameAllowed(_sources['$msg'], fromServer: raw.fromServer, senderId: raw.senderIdentity)) continue;

        route.handle(
          CategorizedMessage(
            messageType: msg,
            payload: result,
            fromServer: raw.fromServer,
            senderIdentity: raw.senderIdentity,
          ),
          context,
        );
      } catch (e) {
        if (kDebugMode) log("Error parsing command: $e");
      }
    }
  }

  /// The text of a backend room system line, or null if [frame] is not one.
  ///
  /// The backend publishes moderation lines («X banned Y», «X blocked Y for
  /// 1h») as `{Action: SendBroadcastMessage, UserName: 'room', MessageContent:
  /// '<plain localized text>'}` (RoomController::banRoom, EnteranceController).
  /// MessageContent is not JSON, so the envelope unwrapping below decoded it to
  /// null and the line was dropped — nothing else in the app read it.
  ///
  /// Only a server-published frame ([fromServer]) is accepted: every room
  /// member may publish data, so a member could otherwise send this envelope
  /// and print any text as a system line.
  ///
  /// The per-user «joined the room» broadcast (EnterRoomZigoRequest) is
  /// deliberately skipped: every client already renders the entry from the
  /// entering client's `joinRoom` chat, localized per viewer. It carries the
  /// joiner's name and id (`UserId`), while both moderation lines carry the
  /// room owner's id — so a joiner literally named 'room' is told apart by
  /// [roomOwnerId] (unknown before enter-room lands: the name decides alone).
  static String? systemLineOf(
    Map<String, dynamic> frame, {
    required bool fromServer,
    required int? roomOwnerId,
  }) {
    if (!fromServer) return null;
    if (frame['Action'] != 'SendBroadcastMessage') return null;
    if (frame['UserName'] != 'room') return null;
    if (roomOwnerId != null && '${frame['UserId']}' != '$roomOwnerId') {
      return null;
    }
    final text = frame['MessageContent'];
    if (text is! String) return null;
    final trimmed = text.trim();
    return trimmed.isEmpty ? null : trimmed;
  }

  static int? currentRoomOwnerId() => di<RoomStateManager>().isInVideoRoom
      ? LiveSessions.current.ownerId
      : RoomSession.instance.roomOrNull?.ownerId;

  void dispose() {
    _disposed = true;
    _batchTimer?.cancel();
    _batchTimer = null;
    _queue.clear();
  }
}

class _RawMessage {
  final String command;

  /// Published by the server API, not by a room member.
  final bool fromServer;

  /// The identity the room proved for the publisher; null for the server and for a raw string with no publisher.
  final String? senderIdentity;
  const _RawMessage(this.command, {required this.fromServer, required this.senderIdentity});
}

class _PlaceWireHandler implements RoomWireRouteHandler {
  _PlaceWireHandler(this._handle);

  final void Function(PlaceMessage, BuildContext?) _handle;

  @override
  void handle(CategorizedMessage message, BuildContext? context) => _handle(
        PlaceMessage(
          type: message.messageType,
          payload: message.payload,
          fromServer: message.fromServer,
        ),
        context,
      );

  @override
  void updateTickerProvider(TickerProvider tickerProvider) {}
}
