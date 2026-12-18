// Pull down on the menu page (القائمة): the base data and every feature that shows something there refresh, and the
// pull waits for all of them up to a limit.

import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/menu_refresh.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class _A implements FetchMyDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _B implements FetchUserDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

/// Records the fetch and finishes it only when the test says so.
class _Bloc extends FetchUserDataBloc {
  _Bloc() : super(_A(), _B());
  final asked = <FetchMyDataEvent>[];

  @override
  void add(BaseGetMyDataEvent event) => asked.add(event as FetchMyDataEvent);
}

PlaceEntry _handler(String id, Future<Map<String, Object?>> Function(Map<String, Object?>) call) =>
    PlaceEntry(id: id, feature: 'fake_$id', data: {'call': call});

void main() {
  tearDown(Places.clear);

  test('asks the user data and every handler, and waits for all of them', () async {
    final bloc = _Bloc();
    final slow = Completer<Map<String, Object?>>();
    final order = <String>[];
    Places.register(menuRefreshPlace, _handler('a', (_) async {
      order.add('a');
      return {};
    }));
    Places.register(menuRefreshPlace, _handler('b', (_) {
      order.add('b');
      return slow.future;
    }));

    var finished = false;
    final refresh = refreshMenu(userData: bloc).then((_) => finished = true);
    await Future<void>.delayed(Duration.zero);
    expect(order, ['a', 'b'], reason: 'both handlers are asked, not only the first');
    expect(bloc.asked.single.isLoading, false);

    bloc.asked.single.done!.complete();
    await Future<void>.delayed(Duration.zero);
    expect(finished, false, reason: 'one handler is still working');
    slow.complete({});
    await refresh;
    expect(finished, true);
  });

  test('a handler that fails does not stop the others or the pull', () async {
    final bloc = _Bloc();
    var ranOther = false;
    Places.register(menuRefreshPlace, _handler('bad', (_) async => throw StateError('server down')));
    Places.register(menuRefreshPlace, _handler('ok', (_) async {
      ranOther = true;
      return {};
    }));
    final refresh = refreshMenu(userData: bloc);
    bloc.asked.single.done!.complete();
    await refresh;
    expect(ranOther, true);
  });

  test('a handler that never answers is given up on after the wait', () async {
    final bloc = _Bloc();
    Places.register(menuRefreshPlace, _handler('stuck', (_) => Completer<Map<String, Object?>>().future));
    final refresh = refreshMenu(userData: bloc, wait: const Duration(milliseconds: 30));
    bloc.asked.single.done!.complete();
    await refresh.timeout(const Duration(seconds: 3));
  });

  test('entering the page asks the handlers with onlyIfUnknown and leaves the user data alone', () async {
    final bloc = _Bloc();
    Map<String, Object?>? seen;
    Places.register(menuRefreshPlace, _handler('a', (args) async {
      seen = args;
      return {};
    }));
    await refreshMenu(args: const {'onlyIfUnknown': true}, includeUser: false, userData: bloc);
    expect(seen, {'onlyIfUnknown': true});
    expect(bloc.asked, isEmpty);
  });
}
