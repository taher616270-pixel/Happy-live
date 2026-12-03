import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:general/main.dart' show navKey;
import 'package:general/src/core/app.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/core/services/connectivity_service.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:get_it/get_it.dart';

/// The place a feature fills with a screen the person must complete before the app opens for them (a details form,
/// an agreement). One entry, `builder` a `PlaceWidgetBuilder` whose args carry `missing`, the field names the server
/// says are still missing (`List<String>`). The feature's screen finishes by asking the app for the user again
/// (a my-data fetch): once the server stops saying `needs_info`, the gate lets the person in.
///
/// The base opens the screen when the server says `needs_info` and a feature filled this place, lets nothing but a
/// sign-out leave it (no back, no skip), and judges again with every my-data answer, so a restart does not skip it.
/// A link or a notification that arrives meanwhile waits ([FirstInfoGate.defer]) and opens once the person is let in.
/// If the server has still not answered after 10 seconds (offline), the person is let in and the waiting actions run
/// ([FirstInfoGate.openedWithoutAnswer]); that is intended, the question stays open and is asked again.
/// While the server has not answered (it failed, or there is no network) the question is asked again, on a timer, when
/// the app comes back to the foreground and when the connection returns, until it answers.
/// With no feature in the place, or `needs_info` false, the app opens as usual.
const String firstInfoPlace = 'first_info.screen';

/// The place whose entries prefill the first-info form (what the sign-in already knows); the contract between the base, profile and the sign-in.
const String firstInfoPrefillPlace = 'first_info.prefill';

abstract final class FirstInfoGate {
  const FirstInfoGate._();

  /// Bumped after every judgement: whoever waits for the first answer before drawing the app listens to it.
  static final ValueNotifier<int> answers = ValueNotifier<int>(0);

  /// What the last answer said.
  static bool lastNeedsInfo = false;

  /// The account the server last cleared (`needs_info` false): its app opens without waiting again.
  static int? clearedUserId;

  /// True while the app is held on its loading screen for the first answer (set by whoever holds it).
  static bool waiting = false;

  static final List<VoidCallback> _deferred = [];

  /// Whether the person is held at the details gate (its screen is open, or the first answer is awaited).
  static bool get blocking => waiting || NavObserver.currentRoute.value == Routes.firstInfo;

  /// Whether the app must wait for the first my-data answer before it draws: a feature filled the place and this account
  /// has not been judged yet. With no feature in the place nothing waits.
  static bool mustWaitForAnswer(int? userId) =>
      Places.entries(firstInfoPlace).isNotEmpty && (userId == null || userId == 0 || userId != clearedUserId);

  /// Keeps [action] (opening a link, a notification) for later when the person is held at the gate, and says so; the caller
  /// then does nothing. When not held it returns false and the caller acts at once. The kept actions run when the person
  /// is let in.
  static bool defer(VoidCallback action) {
    if (!blocking) return false;
    _deferred.add(action);
    return true;
  }

  static void _releaseDeferred() {
    if (_deferred.isEmpty) return;
    final run = List<VoidCallback>.of(_deferred);
    _deferred.clear();
    scheduleMicrotask(() {
      for (final action in run) {
        action();
      }
    });
  }

  /// Judges one my-data answer. [navigator] is the app's own unless a test hands one.
  static void apply(MyDataEntity? me, {NavigatorState? navigator}) {
    if (me == null) return;
    lastNeedsInfo = me.needsInfo;
    clearedUserId = me.needsInfo ? null : me.id;
    _stopRetry();
    final nav = navigator ?? navKey.currentState;
    if (nav != null) {
      final open = NavObserver.currentRoute.value == Routes.firstInfo;
      if (me.needsInfo) {
        if (!open && Places.entries(firstInfoPlace).isNotEmpty) {
          nav.pushNamedAndRemoveUntil(Routes.firstInfo, (_) => false);
        }
      } else if (open) {
        nav.pushNamedAndRemoveUntil(Routes.layout, (_) => false);
      }
    }
    if (!me.needsInfo) _releaseDeferred();
    answers.value++;
  }

  /// The user's data could not be had (or did not come in time). While a feature filled the place and the account is not
  /// cleared, ask again: on a timer, when the app returns to the foreground, and when the connection returns.
  static void failed() {
    if (Places.entries(firstInfoPlace).isEmpty || _cleared) return;
    _startRetry();
  }

  /// The person was let in without an answer (offline): the waiting links open, the question stays open.
  static void openedWithoutAnswer() => _releaseDeferred();

  /// Forgets everything of the account (it signed out).
  static void reset() {
    lastNeedsInfo = false;
    clearedUserId = null;
    waiting = false;
    _deferred.clear();
    _stopRetry();
  }

  static bool get _cleared => clearedUserId != null;

  // The question again -------------------------------------------------------

  static const Duration _retryEvery = Duration(seconds: 30);

  static void _refetch() => GetIt.instance<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));

  static Timer? _timer;
  static StreamSubscription<bool>? _connection;
  static bool _listening = false;

  static bool get retrying => _timer != null;

  static void _startRetry() {
    if (_timer != null) return;
    _timer = Timer.periodic(_retryEvery, (_) => _ask());
    _connection = GetIt.instance<ConnectivityService>().connectionStream.listen((connected) {
      if (connected) _ask();
    });
    if (!_listening) {
      _listening = true;
      AppLifecycleSignal.state.addListener(_onLifecycle);
    }
  }

  static void _onLifecycle() {
    if (_timer != null && AppLifecycleSignal.state.value == AppLifecycleState.resumed) _ask();
  }

  static void _ask() {
    if (_cleared || Places.entries(firstInfoPlace).isEmpty) {
      _stopRetry();
      return;
    }
    _refetch();
  }

  static void _stopRetry() {
    _timer?.cancel();
    _timer = null;
    _connection?.cancel();
    _connection = null;
  }
}
