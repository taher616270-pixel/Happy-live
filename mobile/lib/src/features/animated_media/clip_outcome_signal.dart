/// How a one-shot clip ended, as the player that ran it saw it.
///
/// The four cache players in core (alpha / svga / vap / video) sit at the end
/// of the download-and-decode path, so they are the ones that know a clip
/// finished or failed to load. What that means for the queue of clips — which item
/// to drop, which bloc to nudge, how long to wait before the next clip starts —
/// is the owning feature's business, and its module installs the handler that
/// carries it out. The players announce; the feature listens, the same split
/// `EntroSignal` already draws for the entrance effect.
///
/// Nothing installs a handler when no feature owns the queue and every call
/// site is null-aware, so such a build just plays the clip and stops.
abstract class ClipOutcomeHandler {
  /// The alpha player could not load its clip.
  ///
  /// [isStale] is the reporting player's own liveness check. This handler's
  /// work happens on two timers that used to be `Future.delayed` bodies inside
  /// the widget, guarded by its `_isDisposed` flag; the guard travels with the
  /// code, so a player that unmounts mid-wait still drops the advance.
  void onAlphaLoadFailed({required bool Function() isStale});

  /// The alpha player reached the end of a clip. [isStale] as above.
  void onAlphaCompleted({required bool Function() isStale});

  /// The svga player finished a clip, or gave up loading one — both endings
  /// advanced the queue the same way, and still do.
  void onSvgaFinished();

  /// The vap player could not load its clip.
  void onVapLoadFailed();

  /// The vap player reached the end of a clip. [clip] is the url of the clip it played, so the queue can tell the end of a gift it already
  /// released (a stalled one, whose widget was torn down and so answered late) from the end of the gift now playing.
  void onVapCompleted({String? clip});

  /// The video player found no cached file for the clip.
  void onVideoFileMissing();

  /// The video player threw while loading or initialising the file.
  void onVideoLoadFailed();

  /// The video player reached the end of a clip.
  void onVideoEnded();
}

/// Where core hands a playback outcome to whoever owns the clip queue.
class ClipOutcomeSignal {
  ClipOutcomeSignal._();

  /// Installed once by the owning feature at startup, long
  /// before any surface that can play a clip is built. Null in a build with no
  /// owner.
  static ClipOutcomeHandler? handler;
}
