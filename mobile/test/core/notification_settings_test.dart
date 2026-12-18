import 'dart:async';

// ignore: implementation_imports
import 'package:easy_localization/src/localization.dart';
// ignore: implementation_imports
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/notification_settings/notification_settings_cubit.dart';
import 'package:general/src/core/notification_settings/notification_settings_repository.dart';
import 'package:general/src/core/notification_settings/notification_settings_screen.dart';

/// Settings > Notifications reads the server's types with two switches each
/// (in the app, email) and sets one switch at a time. The shapes below follow
/// the server contract of GET/PUT /api/notifications/settings.
Map<String, dynamic> _type(String key,
        {bool mandatory = false, bool inApp = true, bool email = true}) =>
    {
      'key': key,
      'label': 'Label $key',
      'description': 'About $key',
      'mandatory': mandatory,
      'in_app': inApp,
      'email': email,
    };

Map<String, dynamic> _body({
  bool emailConfigured = true,
  String? email = 'a***@gmail.com',
  List<Map<String, dynamic>>? types,
  Object? available = 'derive',
}) {
  final body = {
    'email_configured': emailConfigured,
    if (available == 'derive')
      'email_available': emailConfigured && email != null
    else if (available != null)
      'email_available': available,
    'email': email,
    'groups': [
      {
        'key': 'base',
        'label': 'Base group',
        'types': types ?? [_type('system', mandatory: true), _type('news')],
      },
    ],
  };
  return {'success': true, 'message': 'ok', 'data': body};
}

class _FakeDio implements DioFactory {
  _FakeDio(this.settings);

  Map<String, dynamic> settings;
  final puts = <Map<String, dynamic>>[];
  Completer<void>? hold;
  int? putStatus;

  @override
  Future<Response> get(String path,
          {Map<String, dynamic>? queryParameters,
          Options? options,
          Map<String, dynamic>? headers,
          bool forceRefresh = false,
          Duration? cacheDuration,
          ProgressCallback? onSendProgress,
          CancelToken? cancelToken}) async =>
      Response(
          requestOptions: RequestOptions(path: path),
          statusCode: 200,
          data: settings);

  @override
  Future<Response> put(String path,
      {data,
      Map<String, dynamic>? queryParameters,
      Options? options,
      Map<String, dynamic>? headers,
      ProgressCallback? onSendProgress,
      CancelToken? cancelToken}) async {
    puts.add(Map<String, dynamic>.from(data as Map));
    if (hold != null) await hold!.future;
    if (putStatus != null) {
      throw DioException(
          requestOptions: RequestOptions(path: path),
          response: Response(
              requestOptions: RequestOptions(path: path),
              statusCode: putStatus));
    }
    final d = data;
    for (final g in (settings['data'] as Map)['groups'] as List) {
      for (final t in g['types'] as List) {
        if (t['key'] == d['type']) t[d['channel']] = d['enabled'];
      }
    }
    return Response(
        requestOptions: RequestOptions(path: path),
        statusCode: 200,
        data: settings);
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

void main() {
  group('the parser', () {
    test('reads the contract shape from data', () {
      {
        final s = parseNotificationSettings(_body());
        expect(s.emailConfigured, isTrue);
        expect(s.emailAvailable, isTrue);
        expect(s.email, 'a***@gmail.com');
        expect(s.groups.single.group, 'base');
        final system = s.groups.single.types.first;
        expect(system.mandatory, isTrue);
        expect(system.description, 'About system');
        expect(system.inApp, isTrue);
        expect(system.email, isTrue);
      }
    });

    test('email_available comes from the server, derived when it is absent', () {
      expect(
          parseNotificationSettings(_body(available: false)).emailAvailable,
          isFalse);
      expect(parseNotificationSettings(_body(available: null)).emailAvailable,
          isTrue);
      expect(
          parseNotificationSettings(_body(available: null, email: null))
              .emailAvailable,
          isFalse);
    });

    test('a type without the two switches is skipped, not fatal', () {
      final s = parseNotificationSettings(_body(types: [
        {'key': 'x', 'label': 'X'},
        _type('ok'),
      ]));
      expect(s.groups.single.types.map((t) => t.key), ['ok']);
    });
  });

  group('the switches', () {
    late _FakeDio dio;
    late NotificationSettingsCubit cubit;

    setUp(() async {
      dio = _FakeDio(_body());
      cubit = NotificationSettingsCubit(ApiNotificationSettingsRepository(dio));
      await cubit.load();
    });

    tearDown(() => cubit.close());

    test('the email switch moves at once and sends type, channel, enabled',
        () async {
      dio.hold = Completer<void>();
      final done = cubit.toggle('news', NotificationChannel.email, false);
      await Future<void>.delayed(Duration.zero);
      expect(cubit.state.settings!.type('news')!.email, isFalse);
      expect(cubit.state.pending, {'news|email'});
      dio.hold!.complete();
      await done;
      expect(dio.puts, [
        {'type': 'news', 'channel': 'email', 'enabled': false}
      ]);
      expect(cubit.state.pending, isEmpty);
      expect(cubit.state.settings!.type('news')!.inApp, isTrue);
    });

    test('the in-app switch sends the in_app channel', () async {
      await cubit.toggle('news', NotificationChannel.inApp, false);
      expect(dio.puts.single['channel'], 'in_app');
      expect(cubit.state.settings!.type('news')!.inApp, isFalse);
    });

    test('a mandatory type never sends in_app, email still goes', () async {
      await cubit.toggle('system', NotificationChannel.inApp, false);
      expect(dio.puts, isEmpty);
      expect(cubit.state.settings!.type('system')!.inApp, isTrue);
      await cubit.toggle('system', NotificationChannel.email, false);
      expect(dio.puts.single['type'], 'system');
      expect(cubit.state.settings!.type('system')!.email, isFalse);
    });

    test('a refused change (422) puts the switch back and flags it', () async {
      dio.putStatus = 422;
      await cubit.toggle('news', NotificationChannel.email, false);
      expect(cubit.state.settings!.type('news')!.email, isTrue);
      expect(cubit.state.failedKey, 'news|email');
      expect(cubit.state.pending, isEmpty);
    });

    test('a second tap on the same switch while saving is ignored', () async {
      dio.hold = Completer<void>();
      final first = cubit.toggle('news', NotificationChannel.email, false);
      await Future<void>.delayed(Duration.zero);
      await cubit.toggle('news', NotificationChannel.email, true);
      dio.hold!.complete();
      await first;
      expect(dio.puts, hasLength(1));
    });
  });

  group('the screen', () {
    setUp(() => Localization.load(const Locale('en'),
        translations: Translations(<String, dynamic>{})));
    tearDown(accountLinksSources.clear);

    /// What a feature that links sign-ins puts in the account settings: the "add an email" link of this screen leads there.
    void installAccountLinks() => accountLinksSources.register(AccountLinksSource(
          id: 'links',
          order: 1,
          sectionTitleKey: 'Your account is linked to:',
          linkTitleKey: 'Link another sign-in',
          load: () async => null,
          identityRows: (_) => const [],
        ));

    Future<_FakeDio> pump(
      WidgetTester tester,
      Map<String, dynamic> body, {
      TextDirection dir = TextDirection.ltr,
      Brightness brightness = Brightness.light,
      double textScale = 1.0,
    }) async {
      tester.view.physicalSize = const Size(390 * 3, 2400 * 3);
      tester.view.devicePixelRatio = 3.0;
      addTearDown(tester.view.reset);
      final dio = _FakeDio(body);
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) => MaterialApp(
          theme: ThemeData(brightness: brightness),
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(context).copyWith(
                textScaler: TextScaler.linear(textScale)),
            child: Directionality(textDirection: dir, child: child!),
          ),
          home: NotificationSettingsScreen(
              repository: ApiNotificationSettingsRepository(dio)),
        ),
      ));
      await tester.pump();
      await tester.pump();
      return dio;
    }

    Finder row(String type, String channel) =>
        find.byKey(ValueKey('notification_${type}_$channel'));

    bool switchOf(WidgetTester tester, String type, String channel) =>
        tester
            .widget<Switch>(find.descendant(
                of: row(type, channel), matching: find.byType(Switch)))
            .value;

    Future<void> drain(WidgetTester tester) =>
        tester.pump(const Duration(seconds: 20));

    testWidgets('a user with an email sees the note, both switches per type',
        (tester) async {
      await pump(tester, _body());
      expect(find.text(StringManager.notificationsChannelsNote), findsOneWidget);
      expect(find.text('Label system'), findsOneWidget);
      expect(find.text('About system'), findsOneWidget);
      expect(row('system', 'in_app'), findsOneWidget);
      expect(row('system', 'email'), findsOneWidget);
      expect(row('news', 'in_app'), findsOneWidget);
      expect(row('news', 'email'), findsOneWidget);
      expect(find.text(StringManager.notificationsAddEmail), findsNothing);
      await drain(tester);
    });

    testWidgets('a mandatory App switch is drawn on with a lock and does nothing',
        (tester) async {
      final dio = await pump(tester, _body());
      expect(find.byKey(const ValueKey('notification_system_locked')),
          findsOneWidget);
      expect(find.byKey(const ValueKey('notification_news_locked')),
          findsNothing);
      expect(switchOf(tester, 'system', 'in_app'), isTrue);
      await tester.tap(row('system', 'in_app'));
      await tester.pump();
      expect(dio.puts, isEmpty);
      await drain(tester);
    });

    testWidgets('the heads App and Mail show once and each row has two switches',
        (tester) async {
      await pump(tester, _body());
      expect(find.text(StringManager.notificationsColumnApp), findsOneWidget);
      expect(find.text(StringManager.notificationsColumnMail), findsOneWidget);
      for (final t in ['system', 'news']) {
        final line = find.byKey(ValueKey('notification_type_$t'));
        expect(line, findsOneWidget);
        expect(find.descendant(of: line, matching: find.byType(Switch)),
            findsNWidgets(2));
        expect(find.descendant(of: line, matching: find.text('Label $t')),
            findsOneWidget);
        final app = tester.getCenter(row(t, 'in_app'));
        final mail = tester.getCenter(row(t, 'email'));
        expect(app.dy, mail.dy);
        expect(app.dx, isNot(mail.dx));
      }
      await drain(tester);
    });

    testWidgets('heads sit over their switches, 16+ apart, lock beside the switch',
        (tester) async {
      await pump(tester, _body());
      final heads = find.byType(Text);
      final appHead = tester.getCenter(
          find.text(StringManager.notificationsColumnApp));
      final mailHead = tester.getCenter(
          find.text(StringManager.notificationsColumnMail));
      expect(heads, findsWidgets);
      for (final t in ['system', 'news']) {
        expect(tester.getCenter(row(t, 'in_app')).dx, appHead.dx);
        expect(tester.getCenter(row(t, 'email')).dx, mailHead.dx);
        final sw = find.descendant(of: row(t, 'in_app'), matching: find.byType(Switch));
        final sw2 = find.descendant(of: row(t, 'email'), matching: find.byType(Switch));
        final gap = tester.getRect(sw2).left - tester.getRect(sw).right;
        final gapRtl = tester.getRect(sw).left - tester.getRect(sw2).right;
        expect(gap.abs() >= 16 || gapRtl.abs() >= 16, isTrue);
      }
      final lock = find.byKey(const ValueKey('notification_system_locked'));
      final sys = tester.getRect(find.descendant(
          of: row('system', 'in_app'), matching: find.byType(Switch)));
      expect(tester.getCenter(lock).dy, closeTo(sys.center.dy, 1));
      expect((tester.getCenter(lock).dx - sys.center.dx).abs(), greaterThan(sys.width / 2));
      await drain(tester);
    });

    testWidgets('pressing each switch sends the matching PUT', (tester) async {
      final dio = await pump(tester, _body());
      await tester.tap(row('system', 'email'));
      await tester.pump();
      await tester.pump();
      await tester.tap(row('news', 'in_app'));
      await tester.pump();
      await tester.pump();
      await tester.tap(row('news', 'email'));
      await tester.pump();
      await tester.pump();
      expect(dio.puts, [
        {'type': 'system', 'channel': 'email', 'enabled': false},
        {'type': 'news', 'channel': 'in_app', 'enabled': false},
        {'type': 'news', 'channel': 'email', 'enabled': false},
      ]);
      await drain(tester);
    });

    testWidgets('an account without an email: row shown off with the add line',
        (tester) async {
      installAccountLinks();
      final dio = await pump(tester, _body(email: null));
      expect(row('news', 'email'), findsOneWidget);
      expect(find.text(StringManager.notificationsAddEmail), findsOneWidget);
      expect(find.byKey(const ValueKey('notification_add_email')),
          findsOneWidget);
      expect(switchOf(tester, 'news', 'email'), isFalse);
      await tester.tap(find.descendant(
          of: row('news', 'email'), matching: find.byType(Switch)));
      await tester.pump();
      expect(dio.puts, isEmpty);
      await drain(tester);
    });

    testWidgets('a server without mail: both rows per type, email off and says so',
        (tester) async {
      final dio = await pump(tester, _body(emailConfigured: false));
      for (final t in ['system', 'news']) {
        expect(row(t, 'in_app'), findsOneWidget);
        expect(row(t, 'email'), findsOneWidget);
      }
      expect(find.text(StringManager.notificationsEmailNotEnabled),
          findsOneWidget);
      expect(find.text(StringManager.notificationsAddEmail), findsNothing);
      for (final t in ['system', 'news']) {
        final mail = tester.widget<Switch>(find.descendant(
            of: row(t, 'email'), matching: find.byType(Switch)));
        expect(mail.onChanged, isNull);
        expect(mail.value, isFalse);
      }
      await tester.tap(row('news', 'email'));
      await tester.pump();
      expect(dio.puts, isEmpty);
      await drain(tester);
    });

    testWidgets('after the press the switch holds the new value (200)',
        (tester) async {
      await pump(tester, _body());
      expect(switchOf(tester, 'news', 'email'), isTrue);
      await tester.tap(row('news', 'email'));
      await tester.pump();
      await tester.pump();
      expect(switchOf(tester, 'news', 'email'), isFalse);
      expect(switchOf(tester, 'news', 'in_app'), isTrue);
      await drain(tester);
    });

    testWidgets('a refused change (422) shows the toast and the switch goes back',
        (tester) async {
      final dio = await pump(tester, _body());
      dio.putStatus = 422;
      await tester.tap(row('news', 'email'));
      await tester.pump();
      await tester.pump();
      await tester.pump();
      expect(find.text(StringManager.someThingWrong), findsOneWidget);
      expect(switchOf(tester, 'news', 'email'), isTrue);
      await drain(tester);
    });

    testWidgets('an account without an email and no way to add one installed: the plain note, no link',
        (tester) async {
      expect(accountLinksSources.visible(), isEmpty);
      await pump(tester, _body(email: null));
      expect(row('news', 'email'), findsOneWidget);
      expect(find.text(StringManager.notificationsEmailNotEnabled),
          findsOneWidget);
      expect(find.text(StringManager.notificationsAddEmail), findsNothing);
      expect(find.byKey(const ValueKey('notification_add_email')),
          findsNothing);
      await drain(tester);
    });

    testWidgets('the add-email link is drawn in the ink that reads, not the raw accent',
        (tester) async {
      installAccountLinks();
      await pump(tester, _body(email: null));
      final text = tester.widget<Text>(find.text(StringManager.notificationsAddEmail));
      expect(text.style!.color, AppRole.accentText);
      await drain(tester);
    });

    testWidgets('server without mail and no address: not-enabled wins, no link',
        (tester) async {
      await pump(tester, _body(emailConfigured: false, email: null));
      expect(row('news', 'email'), findsOneWidget);
      expect(find.text(StringManager.notificationsEmailNotEnabled),
          findsOneWidget);
      expect(find.byKey(const ValueKey('notification_add_email')),
          findsNothing);
      await drain(tester);
    });

    testWidgets('email_available=false from the server keeps the row, off',
        (tester) async {
      await pump(tester, _body(available: false));
      expect(row('news', 'email'), findsOneWidget);
      expect(switchOf(tester, 'news', 'email'), isFalse);
      await drain(tester);
    });

    testWidgets('dark, RTL and a large font do not overflow', (tester) async {
      await pump(tester, _body(),
          dir: TextDirection.rtl,
          brightness: Brightness.dark,
          textScale: 1.6);
      expect(tester.takeException(), isNull);
      await drain(tester);
    });
  });
}
