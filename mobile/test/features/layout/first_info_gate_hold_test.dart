// While the person is held at the details gate nothing opens over it (a link, a notification) until they are let in,
// and when the server did not answer the question is asked again until it does.

import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/main.dart' show navKey;
import 'package:general/src/core/app.dart';
import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/core/services/connectivity_service.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/core/services/dynamic_link_handler.dart';
import 'package:general/src/core/services/notification/notification_service.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/layout/layout_module.dart';
import 'package:general/src/core/base/feature_module.dart';

class _Handler implements DeepLinkHandler {
  final List<Uri> handled = [];
  @override
  bool canHandle(DeepLink link) => true;
  @override
  Future<void> handle(BuildContext context, DeepLink link) async => handled.add(link.uri);
}

class _LinkModule implements FeatureModule, DeepLinkProvider {
  _LinkModule(this.deepLinkHandlers);
  @override
  final List<DeepLinkHandler> deepLinkHandlers;
  @override
  void registerDependencies(GetIt di) {}
  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

class _FakeBloc implements FetchUserDataBloc {
  _FakeBloc({this.onAdd});
  final void Function()? onAdd;
  int asked = 0;
  @override
  void add(Object? event) {
    asked++;
    onAdd?.call();
  }
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _FakeConnectivity implements ConnectivityService {
  final controller = StreamController<bool>.broadcast();
  @override
  Stream<bool> get connectionStream => controller.stream;
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

void _fillScreen() => Places.register(
      firstInfoPlace,
      PlaceEntry(id: 'fake', feature: 'fake', data: {
        'builder': ((BuildContext c, Map<String, Object?> args) => const Scaffold(body: Text('FAKE_FIRST_INFO')))
            as PlaceWidgetBuilder,
      }),
    );

void main() {
  tearDown(() async {
    await GetIt.instance.reset();
    Places.clear();
    FirstInfoGate.reset();
    appModules.removeWhere((m) => m is _LinkModule);
    NavObserver.currentRoute.value = Routes.splash;
    DynamicLinkHandler.instance.linkStreamFactory = null;
    DynamicLinkHandler.instance.dispose();
  });

  Future<void> pumpApp(WidgetTester tester, {List<String>? opened}) async {
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        navigatorKey: navKey,
        navigatorObservers: [NavObserver()],
        onGenerateRoute: (s) {
          opened?.add(s.name ?? '');
          return s.name == Routes.firstInfo
              ? LayoutModule().generateRoute(s)
              : MaterialPageRoute<void>(
                  settings: s,
                  builder: (_) => Scaffold(body: Text('ROUTE ${s.name}')),
                );
        },
      ),
    ));
    await tester.pump();
    NavObserver.currentRoute.value = '/';
  }

  Future<void> holdAtGate(WidgetTester tester) async {
    _fillScreen();
    FirstInfoGate.apply(const MyDataEntity(id: 3, needsInfo: true, missingInfo: ['name']));
    await tester.pumpAndSettle();
    expect(find.text('FAKE_FIRST_INFO'), findsOneWidget);
  }

  testWidgets('an action is kept while the person is held and runs once when they are let in', (tester) async {
    await pumpApp(tester);
    await holdAtGate(tester);
    var ran = 0;
    expect(FirstInfoGate.defer(() => ran++), isTrue);
    await tester.pump();
    expect(ran, 0);

    FirstInfoGate.apply(const MyDataEntity(id: 3));
    await tester.pumpAndSettle();
    expect(ran, 1);
    FirstInfoGate.apply(const MyDataEntity(id: 3));
    await tester.pumpAndSettle();
    expect(ran, 1);
  });

  testWidgets('nobody is held: the action is not kept, the caller acts at once', (tester) async {
    await pumpApp(tester);
    expect(FirstInfoGate.defer(() {}), isFalse);
  });

  testWidgets('a notification tapped at the gate opens nothing over it, then opens after the person is let in',
      (tester) async {
    final opened = <String>[];
    await pumpApp(tester, opened: opened);
    await holdAtGate(tester);
    final push = RemoteNotificationModel(raw: {NotificationService.inboxIdKey: '9'});

    NotificationService.openNotification(navKey.currentState!, null, push);
    await tester.pumpAndSettle();
    expect(opened, isNot(contains(Routes.notificationScreen)));
    expect(find.text('FAKE_FIRST_INFO'), findsOneWidget);

    FirstInfoGate.apply(const MyDataEntity(id: 3));
    await tester.pumpAndSettle();
    expect(opened, contains(Routes.notificationScreen));
  });

  testWidgets('a deep link at the gate waits, then is handled once after the person is let in', (tester) async {
    await pumpApp(tester);
    await holdAtGate(tester);
    final handler = _Handler();
    final links = StreamController<Uri>();
    addTearDown(links.close);
    appModules.add(_LinkModule([handler]));
    DynamicLinkHandler.instance.linkStreamFactory = () => links.stream;
    await DynamicLinkHandler.instance.initialize();

    final link = Uri.parse('https://app.example.com/deeplink?data=item_IjI0MSI');
    await tester.runAsync(() async {
      links.add(link);
      await Future<void>.delayed(const Duration(milliseconds: 50));
    });
    expect(handler.handled, isEmpty);

    FirstInfoGate.apply(const MyDataEntity(id: 3));
    await tester.pumpAndSettle();
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    expect(handler.handled, [link]);
  });

  testWidgets('the server did not answer: the question is asked again on a timer and on return to the foreground',
      (tester) async {
    _fillScreen();
    final bloc = _FakeBloc();
    GetIt.instance.registerSingleton<FetchUserDataBloc>(bloc);
    GetIt.instance.registerSingleton<ConnectivityService>(_FakeConnectivity());
    await pumpApp(tester);
    FirstInfoGate.failed();
    expect(FirstInfoGate.retrying, isTrue);

    await tester.pump(const Duration(seconds: 31));
    expect(bloc.asked, 1);
    AppLifecycleSignal.update(AppLifecycleState.paused);
    AppLifecycleSignal.update(AppLifecycleState.resumed);
    expect(bloc.asked, 2);

    FirstInfoGate.apply(const MyDataEntity(id: 3, needsInfo: true));
    await tester.pumpAndSettle();
    expect(FirstInfoGate.retrying, isFalse);
    await tester.pump(const Duration(seconds: 60));
    expect(bloc.asked, 2);
  });

  testWidgets('the connection returning asks once; going offline asks nothing', (tester) async {
    _fillScreen();
    final bloc = _FakeBloc();
    final net = _FakeConnectivity();
    GetIt.instance.registerSingleton<FetchUserDataBloc>(bloc);
    GetIt.instance.registerSingleton<ConnectivityService>(net);
    await pumpApp(tester);
    FirstInfoGate.failed();

    net.controller.add(false);
    await tester.pump(const Duration(milliseconds: 10));
    expect(bloc.asked, 0);
    net.controller.add(true);
    await tester.pump(const Duration(milliseconds: 10));
    expect(bloc.asked, 1);
    FirstInfoGate.reset();
  });

  testWidgets('a retry that is answered with needs_info opens the gate', (tester) async {
    _fillScreen();
    GetIt.instance.registerSingleton<FetchUserDataBloc>(_FakeBloc(
        onAdd: () => FirstInfoGate.apply(const MyDataEntity(id: 3, needsInfo: true, missingInfo: ['name']))));
    GetIt.instance.registerSingleton<ConnectivityService>(_FakeConnectivity());
    await pumpApp(tester);
    FirstInfoGate.failed();
    await tester.pump(const Duration(seconds: 31));
    await tester.pumpAndSettle();
    expect(find.text('FAKE_FIRST_INFO'), findsOneWidget);
  });

  testWidgets('no feature in the place, or an account already cleared: nothing is asked again', (tester) async {
    await pumpApp(tester);
    FirstInfoGate.failed();
    expect(FirstInfoGate.retrying, isFalse);

    _fillScreen();
    FirstInfoGate.apply(const MyDataEntity(id: 3));
    FirstInfoGate.failed();
    expect(FirstInfoGate.retrying, isFalse);
  });

  testWidgets('signing out on this device forgets the cleared account (a next account is judged again)',
      (tester) async {
    await pumpApp(tester);
    FirstInfoGate.apply(const MyDataEntity(id: 3));
    expect(FirstInfoGate.clearedUserId, 3);

    await tester.runAsync(DioFactory.signOutLocally);
    expect(FirstInfoGate.clearedUserId, isNull);
    expect(FirstInfoGate.mustWaitForAnswer(3), isFalse, reason: 'no feature in the place: nothing waits');
    _fillScreen();
    expect(FirstInfoGate.mustWaitForAnswer(3), isTrue);
  });
}
