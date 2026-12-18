// Before the app's first frame the guard waits for the server's first answer about needed details (only when a
// feature filled `first_info.screen`), so the app never flashes before the details screen.

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get_it/get_it.dart';
import 'package:general/main.dart' show navKey;
import 'package:general/src/core/app.dart';
import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/model/my_data_model.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/core/services/connectivity_service.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/layout/layout_module.dart';
import 'package:general/src/features/layout/presentation/first_info_guard.dart';

class _A implements FetchMyDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _B implements FetchUserDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _Net implements ConnectivityService {
  @override
  Stream<bool> get connectionStream => const Stream<bool>.empty();
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _Bloc extends FetchUserDataBloc {
  _Bloc() : super(_A(), _B());
  int fetches = 0;

  @override
  void add(BaseGetMyDataEvent event) {
    if (event is FetchMyDataEvent) fetches++;
  }
}

void _fillScreen() => Places.register(
      firstInfoPlace,
      PlaceEntry(id: 'fake', feature: 'fake', data: {
        'builder': ((BuildContext c, Map<String, Object?> args) => const Scaffold(body: Text('FAKE_FIRST_INFO')))
            as PlaceWidgetBuilder,
      }),
    );

void main() {
  late _Bloc bloc;
  setUp(() {
    bloc = _Bloc();
    GetIt.instance.registerSingleton<FetchUserDataBloc>(bloc);
    GetIt.instance.registerSingleton<ConnectivityService>(_Net());
    FirstInfoGate.clearedUserId = null;
    FirstInfoGate.lastNeedsInfo = false;
  });
  tearDown(() async {
    Places.clear();
    NavObserver.currentRoute.value = Routes.splash;
    const MyDataModel().clearInstance();
    FirstInfoGate.reset();
    await GetIt.instance.reset();
  });

  Future<void> pumpGuard(WidgetTester tester, {Duration wait = const Duration(seconds: 10)}) async {
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        navigatorKey: navKey,
        navigatorObservers: [NavObserver()],
        onGenerateRoute: (s) => s.name == Routes.firstInfo
            ? LayoutModule().generateRoute(s)
            : MaterialPageRoute<void>(
                settings: s,
                builder: (_) => s.name == Routes.layout
                    ? const Scaffold(body: Text('LAYOUT'))
                    : FirstInfoGuard(wait: wait, builder: (_) => const Scaffold(body: Text('APP'))),
              ),
      ),
    ));
    await tester.pump();
    NavObserver.currentRoute.value = '/';
  }

  testWidgets('no feature in the place: the app draws at once and nothing is fetched', (tester) async {
    await pumpGuard(tester);
    expect(find.text('APP'), findsOneWidget);
    expect(bloc.fetches, 0);
  });

  testWidgets('a feature in the place: the app waits (no flash), then opens when the server says nothing is needed',
      (tester) async {
    _fillScreen();
    await pumpGuard(tester);
    expect(find.text('APP'), findsNothing);
    expect(bloc.fetches, 1);
    FirstInfoGate.apply(const MyDataEntity(id: 3));
    await tester.pumpAndSettle();
    expect(find.text('APP'), findsOneWidget);
    expect(find.text('FAKE_FIRST_INFO'), findsNothing);
  });

  testWidgets('needs_info: the app never draws, the details screen opens instead', (tester) async {
    _fillScreen();
    await pumpGuard(tester);
    FirstInfoGate.apply(const MyDataEntity(id: 3, needsInfo: true, missingInfo: ['name']));
    await tester.pumpAndSettle();
    expect(find.text('FAKE_FIRST_INFO'), findsOneWidget);
    expect(find.text('APP'), findsNothing);
  });

  testWidgets('no answer in time (offline): the app opens, a later answer still judges', (tester) async {
    _fillScreen();
    await pumpGuard(tester, wait: const Duration(seconds: 2));
    expect(find.text('APP'), findsNothing);
    await tester.pump(const Duration(seconds: 3));
    expect(find.text('APP'), findsOneWidget);
    expect(FirstInfoGate.retrying, isTrue, reason: 'the question is asked again until the server answers');
    FirstInfoGate.apply(const MyDataEntity(id: 3, needsInfo: true));
    await tester.pumpAndSettle();
    expect(find.text('FAKE_FIRST_INFO'), findsOneWidget);
  });

  testWidgets('an account the server already cleared opens at once (a re-opened layout does not wait again)',
      (tester) async {
    _fillScreen();
    MyDataModel.fromJson(const {'id': 3});
    FirstInfoGate.apply(MyDataModel.getInstance());
    await pumpGuard(tester);
    expect(find.text('APP'), findsOneWidget);
    expect(bloc.fetches, 0);
  });
}
