import 'package:flutter/widgets.dart';

/// Single app-wide foreground/background signal.
///
/// Updated by one observer (`_AppGoAppState.didChangeAppLifecycleState`) so that
/// many widgets (e.g. animated ones) can listen to a single source
/// instead of each registering its own [WidgetsBindingObserver].
///
/// `true` means the app is in the foreground (`AppLifecycleState.resumed`);
/// any other state (paused / inactive / hidden / detached) is treated as not
/// foreground so animations can be paused to save battery.
class AppLifecycleSignal {
  AppLifecycleSignal._();

  static final ValueNotifier<bool> isForeground = ValueNotifier<bool>(true);

  /// The raw lifecycle state, for listeners that must tell an actual background
  /// (`paused`) apart from the transient `inactive` iOS raises for a
  /// control-centre swipe or the app switcher. [isForeground] is deliberately
  /// pessimistic — right for pausing an animation you resume shortly after,
  /// wrong for anything that DISCARDS state, which would then be thrown away
  /// for an interruption the user never actually left the app for.
  static final ValueNotifier<AppLifecycleState> state =
      ValueNotifier<AppLifecycleState>(AppLifecycleState.resumed);

  static void update(AppLifecycleState newState) {
    // isForeground first: its listeners are the older, larger set and none of
    // them read [state], while a [state] listener may well read isForeground.
    isForeground.value = newState == AppLifecycleState.resumed;
    state.value = newState;
  }
}
