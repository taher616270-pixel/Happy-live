import 'package:flutter/foundation.dart';

/// The outgoing-message gate for a stream controller's `chatController.canSendChat`.
/// Every sender (text, emoji, quick games, lucky box, gifts) goes through the
/// kit's `sendMessage`, which asks this gate, so one wrap covers them all.
/// Keeps any gate the kit already installed (comment lock) and adds the
/// stream's chat ban and the server's `write` restriction, which the feature
/// that keeps partial bans registers with [StreamComposerLocks.provide]; with
/// none registered nothing is locked.
bool Function() streamComposerGate(
  bool Function()? existing,
  ValueListenable<bool> banned,
) =>
    () =>
        (existing?.call() ?? true) &&
        !banned.value &&
        !StreamComposerLocks.writeLocked.value;

abstract final class StreamComposerLocks {
  const StreamComposerLocks._();

  static final ValueNotifier<bool> _never = ValueNotifier<bool>(false);

  static ValueListenable<bool> _writeLocked = _never;

  /// True while the server restricts the viewer from writing.
  static ValueListenable<bool> get writeLocked => _writeLocked;

  /// Registering again replaces it.
  static void provide({required ValueListenable<bool> writeLocked}) => _writeLocked = writeLocked;

  static void clear() => _writeLocked = _never;
}
