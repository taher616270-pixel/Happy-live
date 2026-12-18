// A feature registers a notification kind in `inboxRoutes`: a tap on its row opens the feature's page, and the row
// carries its buttons. A kind nobody registered keeps opening the message in full.

import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/notification_detail_screen.dart';
import 'package:general/src/features/layout/notifications/notifications_sheet.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:intl/date_symbol_data_local.dart';


class _Source implements SystemMessagesSource {
  _Source(List<SystemMessageLine> lines)
      : notifier = ValueNotifier(SystemMessagesSnapshot(state: RequestState.loaded, lines: lines));
  final ValueNotifier<SystemMessagesSnapshot> notifier;
  final opened = <int>[];
  int loads = 0;
  @override
  ValueListenable<SystemMessagesSnapshot> get snapshot => notifier;
  @override
  bool get isLoaded => true;
  @override
  void load({bool showLoading = true}) => loads++;
  @override
  void loadMore() {}
  @override
  Future<void> markOpened(int id) async => opened.add(id);
  @override
  Future<void> markAllRead() async {}
  @override
  Future<SystemMessageLine?> lineOf(int id) async => null;
}

SystemMessageLine _line(int id, String title, {String kind = '', Map<String, dynamic> payload = const {}}) =>
    SystemMessageLine(
        id: id, title: title, content: '$title body', created: '', img: '', isRead: false, kind: kind, payload: payload);

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
  });
  tearDown(() {
    inboxRoutes.clear();
    InboxHandled.clear();
    SystemMessagesSources.clear();
  });

  late _Source source;
  final opened = <InboxItem>[];
  final ran = <String>[];
  ActionOutcome Function() outcome = () => const ActionOutcome.done();
  Completer<void>? hold;

  Future<void> pump(WidgetTester tester, List<SystemMessageLine> lines) async {
    opened.clear();
    ran.clear();
    outcome = () => const ActionOutcome.done();
    hold = null;
    source = _Source(lines);
    SystemMessagesSources.provide(source);
    inboxRoutes.register(InboxRoute(
      id: 'profile.friend_request',
      open: (nav, item) {
        opened.add(item);
        nav.push(MaterialPageRoute<void>(builder: (_) => const Scaffold(key: ValueKey('friend_requests_page'))));
      },
      actions: [
        InboxAction(
            id: 'accept',
            label: () => 'Accept',
            run: (item) async {
              ran.add('accept:${item.payload['from']}');
              await hold?.future;
              return outcome();
            }),
        InboxAction(
            id: 'decline',
            label: () => 'Decline',
            when: (item) => item.payload['can_decline'] != false,
            run: (item) async {
              ran.add('decline');
              return outcome();
            }),
      ],
    ));
    final prev = FlutterError.onError;
    FlutterError.onError = (d) {
      if (d.exceptionAsString().contains('overflowed')) return;
      prev?.call(d);
    };
    addTearDown(() => FlutterError.onError = prev);
    // The sheet is 70% of the screen high. On the default 800x600 surface a row's buttons sit on the edge of the list's viewport, where a tap
    // reaches the "All notifications" row under it (and opens a page this test has no route for), so the surface is tall enough for the row.
    tester.view.physicalSize = const Size(800, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        home: Builder(
          builder: (c) => TextButton(onPressed: () => showNotificationsSheet(c), child: const Text('bell')),
        ),
      ),
    ));
    await tester.tap(find.text('bell'));
    await tester.pumpAndSettle();
  }

  testWidgets('a registered kind opens the feature page, not the message, and tells the source it was read',
      (tester) async {
    await pump(tester, [_line(5, 'Sara wants to be friends', kind: 'profile.friend_request', payload: {'from': 9})]);
    await tester.tap(find.text('Sara wants to be friends'));
    await tester.pumpAndSettle();
    expect(find.byKey(const ValueKey('friend_requests_page')), findsOneWidget);
    expect(find.byType(NotificationDetailScreen), findsNothing);
    expect(opened.single.payload['from'], 9);
    expect(opened.single.kind, 'profile.friend_request');
    expect(source.opened, [5]);
  });

  testWidgets('a kind nobody registered, or none, still opens the message in full', (tester) async {
    await pump(tester, [_line(1, 'Other', kind: 'something.else'), _line(2, 'Plain')]);
    expect(find.byKey(const ValueKey('inbox_action_accept')), findsNothing);
    await tester.tap(find.text('Plain'));
    await tester.pumpAndSettle();
    expect(find.byType(NotificationDetailScreen), findsOneWidget);
    expect(opened, isEmpty);
  });

  testWidgets('the buttons sit in the row of their kind only', (tester) async {
    await pump(tester, [
      _line(5, 'Sara wants to be friends', kind: 'profile.friend_request'),
      _line(6, 'Welcome'),
    ]);
    expect(find.byKey(const ValueKey('inbox_action_accept')), findsOneWidget);
    expect(find.byKey(const ValueKey('inbox_action_decline')), findsOneWidget);
    Finder tileOf(String t) => find.ancestor(of: find.text(t), matching: find.byType(AppNotificationTile));
    expect(find.descendant(of: tileOf('Welcome'), matching: find.byType(AppButton)), findsNothing);
  });

  testWidgets('pressing a button runs it with the row, stays on the sheet, then hides the buttons and reloads',
      (tester) async {
    await pump(tester, [_line(5, 'Sara wants to be friends', kind: 'profile.friend_request', payload: {'from': 9})]);
    final loadsBefore = source.loads;
    await tester.tap(find.byKey(const ValueKey('inbox_action_accept')));
    await tester.pumpAndSettle();
    expect(ran, ['accept:9']);
    expect(find.byKey(const ValueKey('friend_requests_page')), findsNothing);
    expect(find.byKey(const ValueKey('inbox_action_accept')), findsNothing);
    expect(find.byKey(const ValueKey('inbox_action_decline')), findsNothing);
    expect(source.loads, loadsBefore + 1);
    expect(InboxHandled.has(5), isTrue);
  });

  testWidgets('a failed button keeps the buttons, shows the reason and does not reload', (tester) async {
    await pump(tester, [_line(5, 'Sara wants to be friends', kind: 'profile.friend_request')]);
    outcome = () => const ActionOutcome.failed('Already answered');
    final loadsBefore = source.loads;
    await tester.tap(find.byKey(const ValueKey('inbox_action_decline')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.byKey(const ValueKey('inbox_action_accept')), findsOneWidget);
    expect(find.text('Already answered'), findsOneWidget);
    expect(source.loads, loadsBefore);
    expect(InboxHandled.has(5), isFalse);
    await tester.pumpAndSettle(const Duration(seconds: 6));
  });

  testWidgets('pressing the same button twice while it runs executes it once', (tester) async {
    await pump(tester, [_line(5, 'Sara wants to be friends', kind: 'profile.friend_request', payload: {'from': 9})]);
    final gate = hold = Completer<void>();
    await tester.tap(find.byKey(const ValueKey('inbox_action_accept')));
    await tester.pump();
    await tester.tap(find.byKey(const ValueKey('inbox_action_accept')), warnIfMissed: false);
    expect(find.byKey(const ValueKey('inbox_action_decline')), findsOneWidget, reason: 'the other button is on screen while one runs');
    // The second press goes through the callback the button was handed, which is what a tap calls: it is null while the first press runs.
    // A tap can miss a button that is busy and then proves nothing about the guards; the callback, if it were not null, would run the action.
    tester.widget<AppButton>(find.byKey(const ValueKey('inbox_action_decline'))).onPressed?.call();
    await tester.pump();
    expect(ran, ['accept:9']);
    expect(ran, isNot(contains('decline')));
    gate.complete();
    await tester.pumpAndSettle();
    expect(ran, ['accept:9']);
    expect(find.byKey(const ValueKey('inbox_action_accept')), findsNothing);
  });

  testWidgets('an action can opt out of a row with when', (tester) async {
    await pump(tester, [_line(5, 'Sara', kind: 'profile.friend_request', payload: {'can_decline': false})]);
    expect(find.byKey(const ValueKey('inbox_action_accept')), findsOneWidget);
    expect(find.byKey(const ValueKey('inbox_action_decline')), findsNothing);
  });

  test('the registry answers only for a registered kind', () {
    inboxRoutes.register(InboxRoute(id: 'a.b', open: (_, __) {}));
    expect(inboxRouteFor('a.b')?.id, 'a.b');
    expect(inboxRouteFor('a.c'), isNull);
    expect(inboxRouteFor(''), isNull);
  });
}
