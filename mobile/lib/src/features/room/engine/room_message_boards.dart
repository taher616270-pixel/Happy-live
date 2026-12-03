import 'package:flutter/widgets.dart';
import 'package:general/src/components/utd_stream/live_session.dart';

/// The route that opens the room's message box (the composer in a modal), for the
/// room the viewer is in. The audio room registers its board, the live stream
/// registers its own; a caller that only wants "write in this room" (the @mention
/// button on a profile) asks here and gets the right one, without naming either.
/// The board it returns writes on THAT room's chat channel.
abstract final class RoomMessageBoards {
  const RoomMessageBoards._();

  static Route<String> Function({String? mention})? _audio;
  static Route<String> Function({String? mention})? _live;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provideAudio(Route<String> Function({String? mention}) board) =>
      _audio = board;

  static void provideLive(Route<String> Function({String? mention}) board) =>
      _live = board;

  static void clear() {
    _audio = null;
    _live = null;
  }

  /// The board of the room the viewer is in: the live's while a live is held,
  /// else the audio room's; null when the matching feature registered none.
  static Route<String>? route({String? mention}) {
    final board = LiveSessions.current.isActive ? _live : _audio;
    return board?.call(mention: mention);
  }
}
