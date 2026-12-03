import 'package:general/src/components/partial_ban/partial_ban.dart';
import 'package:general/src/core/index.dart';

/// The outgoing-message gate for a stream controller's `chatController.canSendChat`.
/// Every sender (text, emoji, quick games, lucky box, gifts) goes through the
/// kit's `sendMessage`, which asks this gate, so one wrap covers them all.
/// Keeps any gate the kit already installed (comment lock) and adds the
/// stream's chat ban and the server's `write` restriction.
bool Function() streamComposerGate(
  bool Function()? existing,
  ValueListenable<bool> banned,
) =>
    () =>
        (existing?.call() ?? true) &&
        !banned.value &&
        !PartialBan.writeLocked.value;
