import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/main.dart' show navKey;
import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/core/services/notification/notification_service.dart';
import 'package:general/src/core/ui/app_notice.dart';

import '../support/push_shapes.dart';

/// Every way a push reaches the app reads it the same, whichever shape the server sent it in (test/support/push_shapes.dart, the server's
/// own output): a tap while the app was in the background, the push that launched the app from the terminated state, and one that arrives
/// while the app is open (the banner, and whether the screen it is about is already open). Each of the three also tells the owner of the
/// push's kind, and the two that open something open the inbox on the notice a push of the inbox names.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  // The route ids are the types the server sends. Each route keeps what it was given.
  final given = <String, Map<String, dynamic>>{};
  // What each screen that was opened was given.
  final openedWith = <String, Object?>{};
  String? openScreen;

  setUp(() {
    notificationRoutes.clear();
    pushPayloadReaders.clear();
    given.clear();
    openedWith.clear();
    openScreen = null;
    AppNotice.resetForTest();
    for (final id in ['example-update', 'example-count']) {
      notificationRoutes.register(NotificationRoute(
        id: id,
        alreadyOnScreen: (data) => openScreen != null && '${data['item_id']}' == openScreen,
        open: (nav, data) {
          given[id] = data;
          nav.pushNamed('/$id');
        },
      ));
    }
    // A feature that names a push by the fields it carries, when the server names none.
    pushPayloadReaders.register(PushPayloadReader(
      id: 'untyped',
      typeOf: (raw) => raw['topic_id'] != null && raw['sender_name'] != null ? 'example-update' : null,
    ));
  });

  Widget app() => ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          navigatorKey: navKey,
          onGenerateRoute: (settings) {
            openedWith[settings.name ?? ''] = settings.arguments;
            return MaterialPageRoute<void>(
              settings: settings,
              builder: (_) => Text('screen ${settings.name}'),
            );
          },
        ),
      );

  // The two ways a push is tapped: the app in the background, and the app that was not running.
  final ways = <String, void Function(RemoteMessage)>{
    'in the background': (m) => NotificationService().onOpenedFromBackground(m),
    'from the terminated state': (m) => NotificationService().onLaunchedFromPush(m),
  };

  // The pushes of the sorts, the route each one should open, and what that route should be given.
  final cases = <({String name, Map<String, dynamic> data, String route, void Function(Map<String, dynamic>) check})>[
    (
      name: 'a push that names a type and the sender, to one recipient',
      data: typedOne,
      route: 'example-update',
      check: (d) {
        expect(d['type'], 'example-update');
        expect(d['item_id'], '5');
        expect((d['user'] as Map)['user_id'], 7);
      },
    ),
    (
      name: 'a push that names a type and the sender, to several recipients',
      data: typedMany,
      route: 'example-update',
      check: (d) {
        expect(d['type'], 'example-update');
        expect(d['item_id'], '5');
        expect((d['user'] as Map)['user_id'], 7);
      },
    ),
    (
      name: 'a number in the data, to one recipient',
      data: numberOne,
      route: 'example-count',
      check: (d) => expect('${d['count']}', '12'),
    ),
    (
      name: 'a number in the data, to several recipients',
      data: numberMany,
      route: 'example-count',
      check: (d) => expect('${d['count']}', '12'),
    ),
    (
      name: 'a push that names no type, to one recipient',
      data: untypedOne,
      route: 'example-update',
      check: (d) => expect(d['topic_id'], 'c1'),
    ),
    (
      name: 'a push that names no type, to several recipients',
      data: untypedMany,
      route: 'example-update',
      check: (d) => expect(d['topic_id'], 'c1'),
    ),
  ];

  group('a tap on a push while the app was in the background', () {
    for (final c in cases) {
      testWidgets('opens the route of ${c.name}', (tester) async {
        await tester.pumpWidget(app());
        NotificationService().onOpenedFromBackground(RemoteMessage(data: c.data));
        await tester.pumpAndSettle();
        expect(find.text('screen /${c.route}'), findsOneWidget);
        c.check(given[c.route]!);
      });
    }
  });

  group('the push that launched the app from the terminated state', () {
    setUp(NotificationService.markAppReady);

    for (final c in cases) {
      testWidgets('opens the route of ${c.name}', (tester) async {
        await tester.pumpWidget(app());
        NotificationService().onLaunchedFromPush(RemoteMessage(data: c.data));
        await tester.pumpAndSettle();
        expect(find.text('screen /${c.route}'), findsOneWidget);
        c.check(given[c.route]!);
      });
    }

    testWidgets('waits for the app to be mounted, then opens the same route with the same fields', (tester) async {
      await tester.pumpWidget(const SizedBox());
      expect(navKey.currentState, isNull);
      NotificationService().onLaunchedFromPush(const RemoteMessage(data: typedOne));
      expect(given, isEmpty);

      await tester.pumpWidget(app());
      await tester.pump(const Duration(milliseconds: 300));
      await tester.pumpAndSettle();

      expect(find.text('screen /example-update'), findsOneWidget);
      expect(given['example-update']!['item_id'], '5');
      expect((given['example-update']!['user'] as Map)['name'], 'Sama');
    });
  });

  group('the base\'s own type, sent to one recipient', () {
    final bans = <String, Map<String, dynamic>>{'with no data': noDataOne, 'with the notice of the inbox it was written to': banOne};

    for (final way in ways.entries) {
      for (final ban in bans.entries) {
        testWidgets('a ban push ${ban.key} taps through to the welcome screen (${way.key})', (tester) async {
          NotificationService.markAppReady();
          await tester.pumpWidget(app());
          navKey.currentState!.pushNamed('/somewhere');
          await tester.pumpAndSettle();

          way.value(RemoteMessage(data: ban.value));
          await tester.pumpAndSettle();

          expect(find.text('screen ${Routes.welcome}'), findsOneWidget);
          expect(find.text('screen ${Routes.notificationScreen}'), findsNothing, reason: 'the base type is handled before the inbox is');
          expect(navKey.currentState!.canPop(), isFalse);
        });
      }
    }
  });

  group('a notice of the inbox that no feature claims', () {
    for (final way in ways.entries) {
      testWidgets('opens the notifications page on the row the push names (${way.key})', (tester) async {
        NotificationService.markAppReady();
        await tester.pumpWidget(app());

        way.value(const RemoteMessage(data: inboxOne));
        await tester.pumpAndSettle();

        expect(find.text('screen ${Routes.notificationScreen}'), findsOneWidget);
        expect(openedWith[Routes.notificationScreen], {'id': 1});
      });

      testWidgets('a push that names no row and is no notice leaves the person where they are (${way.key})', (tester) async {
        NotificationService.markAppReady();
        await tester.pumpWidget(app());
        navKey.currentState!.pushNamed('/somewhere');
        await tester.pumpAndSettle();

        way.value(const RemoteMessage(data: kindOne));
        await tester.pumpAndSettle();

        expect(find.text('screen /somewhere'), findsOneWidget);
        expect(openedWith.containsKey(Routes.notificationScreen), isFalse);
      });
    }
  });

  group('a push that arrives while the app is open', () {
    const note = RemoteNotification(title: 'Sama', body: 'hello');

    test('the banner has the text, the picture from the data, and the push a tap opens (both shapes)', () {
      for (final data in [typedOne, typedMany]) {
        final notice = NotificationService.noticeFor(RemoteMessage(data: data, notification: note));
        expect(notice, isNotNull, reason: '$data');
        expect(notice!.title, 'Sama');
        expect(notice.body, 'hello');
        expect(notice.imageUrl, 'https://cdn.example.com/pics/one.png');
        expect(notice.push.type, 'example-update');
        expect(notice.push.raw['item_id'], '5');
      }
    });

    test('the screen the push is about is already open: no banner (both shapes)', () {
      openScreen = '5';
      for (final data in [typedOne, typedMany]) {
        expect(NotificationService.noticeFor(RemoteMessage(data: data, notification: note)), isNull, reason: '$data');
      }
    });

    test('another screen is open: the banner shows (both shapes)', () {
      openScreen = '6';
      for (final data in [typedOne, typedMany]) {
        expect(NotificationService.noticeFor(RemoteMessage(data: data, notification: note)), isNotNull, reason: '$data');
      }
    });

    test('a push with no text and no title has no banner', () {
      expect(NotificationService.noticeFor(const RemoteMessage(data: typedOne)), isNull);
    });

    // The banner is drawn here, and a picture needs the image cache: these two have none (the picture is checked through noticeFor above).
    for (final data in [typedOnePlain, typedManyPlain]) {
      testWidgets('the banner is drawn, and a tap on it opens the route (${data['message-type']})', (tester) async {
        await tester.pumpWidget(app());
        NotificationService().onForegroundPush(RemoteMessage(data: data, notification: note));
        await tester.runAsync(pumpEventQueue);
        await tester.pump(const Duration(milliseconds: 500));
        expect(find.text('hello'), findsOneWidget);

        await tester.tap(find.text('hello'));
        await tester.pumpAndSettle();

        expect(find.text('screen /example-update'), findsOneWidget);
        expect(given['example-update']!['item_id'], '5');
        expect((given['example-update']!['user'] as Map)['user_id'], 7);
      });

      testWidgets('no banner while that screen is open (${data['message-type']})', (tester) async {
        openScreen = '5';
        await tester.pumpWidget(app());
        NotificationService().onForegroundPush(RemoteMessage(data: data, notification: note));
        await tester.runAsync(pumpEventQueue);
        await tester.pump(const Duration(milliseconds: 500));
        expect(find.text('hello'), findsNothing);
      });
    }
  });

  group('the owner of the push\'s kind is told, whichever way the push arrives', () {
    final told = <Map<String, dynamic>>[];

    setUp(() {
      PushKinds.clear();
      told.clear();
      PushKinds.register(PushKind('example-kind', onReceived: told.add));
    });
    tearDown(PushKinds.clear);

    final entries = <String, void Function(RemoteMessage)>{
      'a tap while the app was in the background': (m) => NotificationService().onOpenedFromBackground(m),
      'the push that launched the app from the terminated state': (m) => NotificationService().onLaunchedFromPush(m),
      'a push that arrives while the app is open': (m) => NotificationService().onForegroundPush(m),
    };

    for (final entry in entries.entries) {
      testWidgets('${entry.key}: the owner gets the push as it was sent, once', (tester) async {
        NotificationService.markAppReady();
        await tester.pumpWidget(app());

        entry.value(const RemoteMessage(data: kindOne));
        await tester.pumpAndSettle();

        expect(told, [kindOne]);
      });

      testWidgets('${entry.key}: a kind nobody owns, and a push with no kind, tell nobody', (tester) async {
        NotificationService.markAppReady();
        await tester.pumpWidget(app());

        entry.value(const RemoteMessage(data: {'data': '{"kind":"another-kind"}'}));
        entry.value(const RemoteMessage(data: untypedOne));
        entry.value(const RemoteMessage(data: noDataOne));
        await tester.pumpAndSettle();

        expect(told, isEmpty);
      });
    }

    testWidgets('a data-only push (the ban) tells its owner and draws no banner', (tester) async {
      PushKinds.register(PushKind('ban_changed', onReceived: told.add));
      await tester.pumpWidget(app());
      final texts = find.byType(Text).evaluate().length;

      NotificationService().onForegroundPush(const RemoteMessage(data: banDataOnly));
      await tester.runAsync(pumpEventQueue);
      await tester.pump(const Duration(milliseconds: 500));

      expect(told, [banDataOnly]);
      expect(find.byType(Text).evaluate().length, texts, reason: 'nothing was drawn over the screen');
    });
  });

  group('a push whose JSON is broken', () {
    final broken = <String, Map<String, dynamic>>{
      'data': {'message-type': '"example-update"', 'data': '{"item_id":"5","tag":', 'user': '{oops'},
      'type': {'message-type': '"ex', 'data': '{"item_id":"5"}', 'user': userJson},
      'every field': {'message-type': '"', 'data': '{', 'user': '{', 'title': '{', 'body': '['},
    };

    for (final entry in broken.entries) {
      testWidgets('${entry.key}: none of the three ways in throws', (tester) async {
        NotificationService.markAppReady();
        await tester.pumpWidget(app());
        final message = RemoteMessage(data: entry.value, notification: const RemoteNotification(title: 'T', body: 'B'));

        NotificationService().onOpenedFromBackground(message);
        await tester.pumpAndSettle();
        NotificationService().onLaunchedFromPush(message);
        await tester.pumpAndSettle();
        NotificationService().onForegroundPush(message);
        await tester.runAsync(pumpEventQueue);
        await tester.pump(const Duration(seconds: 30));
        await tester.pumpAndSettle();

        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('the type is still read when only the data is broken, so the route opens', (tester) async {
      await tester.pumpWidget(app());
      NotificationService().onOpenedFromBackground(
          const RemoteMessage(data: {'message-type': '"example-update"', 'data': '{"item_id":"5","tag":', 'user': '{oops'}));
      await tester.pumpAndSettle();
      expect(find.text('screen /example-update'), findsOneWidget);
      expect(given['example-update']!['data'], '{"item_id":"5","tag":');
      expect(given['example-update']!['user'], '{oops');
    });
  });
}
