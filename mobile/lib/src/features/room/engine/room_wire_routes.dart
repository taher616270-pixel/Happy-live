import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/features/room/room_scene.dart' show FrameSource;

/// One parsed realtime message, as the room's processor hands it to the route
/// that owns its type.
class CategorizedMessage {
  final String messageType;
  final Map<String, dynamic> payload;

  /// Published by the backend (no sender identity), not by a room member. Every
  /// member can publish data, so a handler that changes what the whole room
  /// shows or loads must check this.
  final bool fromServer;

  /// The identity the room authenticated for the publisher (the plain user id); null for a frame the backend published.
  final String? senderIdentity;

  const CategorizedMessage({
    required this.messageType,
    required this.payload,
    this.fromServer = false,
    this.senderIdentity,
  });
}

/// What a route's handler is built with: the room it serves and who the viewer is.
class RoomWireContext {
  const RoomWireContext({
    required this.roomId,
    required this.userModelId,
    required this.isHost,
    required this.tickerProvider,
  });

  final String roomId;
  final String userModelId;
  final bool isHost;
  final TickerProvider tickerProvider;
}

/// Handles the messages of the types its route claims.
abstract interface class RoomWireRouteHandler {
  /// [context] is the room screen's, when it is still mounted.
  void handle(CategorizedMessage message, BuildContext? context);

  /// The screen's ticker changed (a minimized room restored): handlers that
  /// animate swap theirs.
  void updateTickerProvider(TickerProvider tickerProvider);
}

/// A set of message types and the handler that owns them. A feature registers
/// the routes of the messages it understands; the room's processor builds one
/// handler per route for each room it serves and sends each message to the
/// route that claims its type. A type no route claims goes to the wire handlers.
class RoomWireRoute implements SlotEntry {
  const RoomWireRoute({
    required this.id,
    required this.types,
    required this.create,
    this.feature,
    this.order = 0,
    this.sources = const {},
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// The `message` names this route claims.
  final Set<String> types;

  /// Who may publish each type (see [FrameSource]); a type not named here is anyone's.
  final Map<String, FrameSource> sources;

  final RoomWireRouteHandler Function(RoomWireContext context) create;
}

final SlotRegistry<RoomWireRoute> roomWireRoutes =
    SlotRegistry<RoomWireRoute>('room.wire_route');

/// Lets the feature that draws server gift frames see them before they are
/// dispatched (the room reads the per-receiver charisma totals they carry).
abstract final class RoomServerGiftFrameTap {
  const RoomServerGiftFrameTap._();

  static void Function(Map<String, dynamic> content)? _tap;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(void Function(Map<String, dynamic> content) tap) =>
      _tap = tap;

  static void clear() => _tap = null;

  static void call(Map<String, dynamic> content) => _tap?.call(content);
}
