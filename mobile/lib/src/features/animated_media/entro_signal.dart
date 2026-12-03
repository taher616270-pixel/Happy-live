import 'package:flutter/foundation.dart';

/// App-wide channel for the room-entrance ("entro") effect.
///
/// Publishing and drawing are two different jobs in two different layers. The
/// four cache players in core (alpha / svga / vap / video) sit at the end of
/// the download-and-decode path, so they are the ones that know a queued item
/// carries an entrance payload — they announce it here. Mounting the animation
/// belongs to whichever shell the user is in, so `features/room` and
/// `features/live` each listen and build their own `ShowEntroWidget`.
///
/// The value is the raw `wappel` payload (image, type, key map, user name and
/// avatar); `null` means nothing is playing. Whoever finishes — or leaves the
/// room — sets it back to `null`.
///
/// Keeping the notifier here rather than as a static on the widget is what
/// lets core announce the effect without importing the feature that draws it.
class EntroSignal {
  EntroSignal._();

  static final ValueNotifier<Map<String, dynamic>?> showEntro =
      ValueNotifier<Map<String, dynamic>?>(null);
}
