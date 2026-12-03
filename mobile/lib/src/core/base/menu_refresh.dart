import 'dart:async';

import 'package:general/src/core/base/menu_places.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// The place every feature that shows something on the menu page (القائمة) fills to refresh it on a pull down: each
/// entry keeps under `call` a `Future<Map<String, Object?>> Function(Map<String, Object?> args)`; [refreshMenu]
/// asks all of them at once. Args: `onlyIfUnknown` (entering the page: skip what is already on screen).
const String menuRefreshPlace = 'menu.refresh';

/// Refreshes the menu page: the signed-in user's data, and every handler of [menuRefreshPlace]. Waits for all of them, up
/// to [wait]; a handler that fails or is slow never holds the others, nor the page.
Future<void> refreshMenu({
  Map<String, Object?> args = const {},
  Duration wait = const Duration(seconds: 15),
  FetchUserDataBloc? userData,
  bool includeUser = true,
}) {
  final jobs = <Future<Object?>>[];
  if (includeUser) {
    final done = Completer<void>();
    (userData ?? di<FetchUserDataBloc>()).add(FetchMyDataEvent(isLoading: false, done: done));
    jobs.add(done.future);
  }
  for (final entry in Places.entries(menuRefreshPlace)) {
    final call = entry.get<Future<Map<String, Object?>> Function(Map<String, Object?>)>('call');
    if (call == null) continue;
    jobs.add(Future<Object?>.sync(() => call(args)));
  }
  return Future.wait(jobs.map((job) => job.then<void>((_) {}, onError: (Object _) {})))
      .timeout(wait, onTimeout: () => const <void>[])
      .then((_) {});
}
