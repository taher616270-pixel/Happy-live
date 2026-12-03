import 'package:flutter/widgets.dart';

import 'package:general/src/features/mall/wear_changed.dart';

/// "Something may have been granted to me from outside the app" - the one gate
/// that turns such a hint into a [WearChanged] plus a re-read of the user's own
/// data (dress, avatar). An admin grant lands on the server only; without this
/// the bag and the avatar showed it after a manual pull-to-refresh (app#158).
///
/// The inventory owns the gate and wires what it re-reads ([refreshUser]) and which
/// screens care ([wearSurfaceVisible]) at start-up; the base only tells it the push
/// kind ([PushKinds]). The re-read goes through the existing blocs; FetchUserDataBloc does not
/// coalesce, so a refresh may overlap a pull-to-refresh - both read the same
/// my-data and the last response wins.
class WearRefreshGate {
  WearRefreshGate._();

  /// One refresh per window, whatever number of hints arrive inside it.
  static const Duration debounce = Duration(seconds: 2);

  static VoidCallback? refreshUser;
  static bool Function()? wearSurfaceVisible;

  /// Test seam.
  static DateTime Function() now = DateTime.now;

  static DateTime? _lastFired;
  static bool _wasAway = false;
  static bool _pending = false;

  @visibleForTesting
  static bool get pending => _pending;

  /// Fires the refresh unless one fired inside [debounce]. Returns whether it did.
  static bool request() {
    _pending = false;
    final t = now();
    final last = _lastFired;
    if (last != null && t.difference(last) < debounce) return false;
    _lastFired = t;
    WearChanged.notifyChanged();
    refreshUser?.call();
    return true;
  }

  /// A grant push arrived. On Mine / the bag it refreshes now; anywhere else it
  /// is kept pending until the user first lands on one of them (one flag, cleared
  /// when the refresh runs).
  static void requestFromPush() {
    if (wearSurfaceVisible?.call() == true) {
      request();
    } else {
      _pending = true;
    }
  }

  /// Call when the visible screen may have become Mine / the bag (route change,
  /// tab change). Runs the pending refresh, if any.
  static void onSurfaceMaybeEntered() {
    if (!_pending || wearSurfaceVisible?.call() != true) return;
    request();
  }

  /// Feed every lifecycle change. Only a real return from the background counts:
  /// `inactive` alone (iOS control centre, a permission dialog) is not a return.
  /// A return refreshes only when Mine or the bag is what the user lands on.
  static void onLifecycle(AppLifecycleState state) {
    if (state == AppLifecycleState.paused ||
        state == AppLifecycleState.hidden) {
      _wasAway = true;
      return;
    }
    if (state != AppLifecycleState.resumed || !_wasAway) return;
    _wasAway = false;
    if (wearSurfaceVisible?.call() != true) return;
    request();
  }

  /// A new session starts (login / switch account): what the previous account
  /// left behind is dropped. The wiring ([refreshUser], [wearSurfaceVisible]) is
  /// installed once at start-up and must survive this, or every grant after a
  /// login in the same run is silently ignored (app#158).
  static void resetSession() {
    _lastFired = null;
    _wasAway = false;
    _pending = false;
  }

  /// Tests only: also drops the wiring and the clock.
  @visibleForTesting
  static void reset() {
    refreshUser = null;
    wearSurfaceVisible = null;
    now = DateTime.now;
    _lastFired = null;
    _wasAway = false;
    _pending = false;
  }
}
