import 'package:flutter/widgets.dart';

/// The route that opens the broadcast's message box (the composer in a modal).
/// A caller that only wants "write in this broadcast" (the @mention button on
/// a profile) asks here. The live module registers the board.
abstract final class LiveMessageBoards {
  const LiveMessageBoards._();

  static Route<String> Function({String? mention})? _board;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(Route<String> Function({String? mention}) board) =>
      _board = board;

  static void clear() => _board = null;

  static Route<String>? route({String? mention}) => _board?.call(mention: mention);
}
