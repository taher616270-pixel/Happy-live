import 'package:flutter/widgets.dart';

/// "Put me on air" as the rest of the app sees it. The room feature provides
/// the real flow (the audio room / live chooser, the exit-first ordering); a
/// build without it has nobody to provide it, [available] is false and the
/// buttons that would call it are not drawn.
abstract final class StartLivePort {
  const StartLivePort._();

  static Future<void> Function(BuildContext context)? _start;

  /// Whether anything can start a live right now.
  static bool get available => _start != null;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(Future<void> Function(BuildContext context) start) =>
      _start = start;

  static Future<void> start(BuildContext context) async => _start?.call(context);

  static Future<void> Function(BuildContext context)? _chooser;

  /// Whether a live is on offer next to the audio room, so the home header
  /// button can ask which one the user wants.
  static bool get hasChooser => _chooser != null;

  /// The small audio/live chooser the home header opens.
  static void provideChooser(Future<void> Function(BuildContext context) show) =>
      _chooser = show;

  static Future<void> showChooser(BuildContext context) async =>
      _chooser?.call(context);

  static void clear() {
    _start = null;
    _chooser = null;
  }
}
