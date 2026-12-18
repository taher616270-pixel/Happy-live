// The gate after sign-in: a feature fills `first_info.screen`; when the server says needs_info the app opens that
// screen, nothing but a sign-out leaves it, and with no feature (or needs_info false) the app opens as usual.

import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/main.dart' show navKey;
import 'package:general/src/core/app.dart';
import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/model/my_data_model.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/features/layout/layout_module.dart';

void _fillScreen() => Places.register(
      firstInfoPlace,
      PlaceEntry(id: 'fake', feature: 'fake', data: {
        'builder': ((BuildContext c, Map<String, Object?> args) =>
            Scaffold(body: Text('FAKE_FIRST_INFO ${(args['missing'] as List).join(',')}'))) as PlaceWidgetBuilder,
      }),
    );

void main() {
  tearDown(() {
    Places.clear();
    NavObserver.currentRoute.value = Routes.splash;
    const MyDataModel().clearInstance();
  });

  Future<void> pumpApp(WidgetTester tester) async {
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        navigatorKey: navKey,
        navigatorObservers: [NavObserver()],
        onGenerateRoute: (s) => s.name == Routes.firstInfo
            ? LayoutModule().generateRoute(s)
            : MaterialPageRoute<void>(
                settings: s,
                builder: (_) => Scaffold(body: Text(s.name == Routes.layout ? 'LAYOUT' : 'APP_HOME')),
              ),
      ),
    ));
    await tester.pump();
    NavObserver.currentRoute.value = '/';
  }

  testWidgets('with no feature in the place the app opens as usual even when the server says needs_info',
      (tester) async {
    await pumpApp(tester);
    FirstInfoGate.apply(const MyDataEntity(needsInfo: true));
    await tester.pumpAndSettle();
    expect(find.text('APP_HOME'), findsOneWidget);
    expect(find.byKey(const ValueKey('first_info_sign_out')), findsNothing);
  });

  testWidgets('a feature screen opens on needs_info, with the missing names, and nothing leaves it but a sign-out',
      (tester) async {
    _fillScreen();
    MyDataModel.fromJson(const {'id': 1, 'needs_info': true, 'missing_info': ['name', 'birthday']});
    await pumpApp(tester);
    FirstInfoGate.apply(MyDataModel.getInstance());
    await tester.pumpAndSettle();
    expect(find.text('FAKE_FIRST_INFO name,birthday'), findsOneWidget);
    expect(find.byKey(const ValueKey('first_info_sign_out')), findsOneWidget);
    expect(find.text('APP_HOME'), findsNothing);

    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.text('FAKE_FIRST_INFO name,birthday'), findsOneWidget);

    // judged again with the next answer: still needed, nothing opens twice
    FirstInfoGate.apply(MyDataModel.getInstance());
    await tester.pumpAndSettle();
    expect(find.text('FAKE_FIRST_INFO name,birthday'), findsOneWidget);
  });

  testWidgets('the screen cannot be popped back to what is under it', (tester) async {
    _fillScreen();
    await pumpApp(tester);
    unawaited(navKey.currentState!.pushNamed(Routes.firstInfo));
    await tester.pumpAndSettle();
    expect(find.textContaining('FAKE_FIRST_INFO'), findsOneWidget);
    await navKey.currentState!.maybePop();
    await tester.pumpAndSettle();
    expect(find.text('APP_HOME'), findsNothing);
    expect(find.textContaining('FAKE_FIRST_INFO'), findsOneWidget);
  });

  testWidgets('needs_info false: the app opens as usual', (tester) async {
    _fillScreen();
    await pumpApp(tester);
    FirstInfoGate.apply(const MyDataEntity());
    await tester.pumpAndSettle();
    expect(find.text('APP_HOME'), findsOneWidget);
    expect(find.textContaining('FAKE_FIRST_INFO'), findsNothing);
  });

  testWidgets('once the server stops saying needs_info the screen gives way to the app', (tester) async {
    _fillScreen();
    await pumpApp(tester);
    FirstInfoGate.apply(const MyDataEntity(needsInfo: true, missingInfo: ['name']));
    await tester.pumpAndSettle();
    expect(find.textContaining('FAKE_FIRST_INFO'), findsOneWidget);
    FirstInfoGate.apply(const MyDataEntity());
    await tester.pumpAndSettle();
    expect(find.text('LAYOUT'), findsOneWidget);
    expect(find.textContaining('FAKE_FIRST_INFO'), findsNothing);
  });

  test('my-data carries needs_info and missing_info; an answer without them says nothing is needed', () {
    final needs = MyDataModel.fromJson(const {
      'id': 5,
      'needs_info': true,
      'missing_info': ['name', 'photo', 7, '']
    });
    expect(needs.needsInfo, isTrue);
    expect(needs.missingInfo, ['name', 'photo']);
    const MyDataModel().clearInstance();
    final none = MyDataModel.fromJson(const {'id': 6});
    expect(none.needsInfo, isFalse);
    expect(none.missingInfo, isEmpty);
    expect(none.extras.toString(), isNot(contains('needs_info')));
  });
}
