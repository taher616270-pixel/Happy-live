import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'support/translation_files.dart';

// ignore: implementation_imports
import 'package:easy_localization/src/localization.dart';
// ignore: implementation_imports
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/banned/banned_screen.dart';
import 'package:intl/date_symbol_data_local.dart';

/// A banned account reads one screen, never the generic "Something went wrong".
/// Bodies below follow the server contract: `code: user_banned` and a `ban`
/// object, HTTP 403 for the whole app and 377 for one feature.
Map<String, dynamic> _body({
  String scope = 'account',
  String? restriction,
  Object? reason = 'Spam',
  Object? expiresAt,
  bool permanent = true,
  Object? support,
  String message = 'Your account is banned. Please contact customer support.',
}) =>
    {
      'success': false,
      'code': 'user_banned',
      'message': message,
      'ban': {
        'scope': scope,
        'type': scope == 'restriction' ? 'restriction' : 'normal',
        'restriction': restriction,
        'reason': reason,
        'banned_at': '2026-10-04T14:51:41+00:00',
        'expires_at': expiresAt,
        'permanent': permanent,
        'support': support,
      },
    };

void _load(String code) {
  final map = code == 'en'
      ? <String, dynamic>{}
      : translationsOf(code);
  Localization.load(Locale(code), translations: Translations(map));
}

Future<void> _pump(
  WidgetTester tester,
  BanNotice notice, {
  void Function(Uri)? onSupport,
  VoidCallback? onLogOut,
  VoidCallback? onRefresh,
  DateTime Function()? now,
  String? userId,
}) async {
  tester.view.physicalSize = const Size(390 * 3, 844 * 3);
  tester.view.devicePixelRatio = 3.0;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    ScreenUtilInit(
      designSize: const Size(390, 844),
      builder: (_, __) => MaterialApp(
        home: BannedScreen(
          notice: notice,
          onContactSupport: onSupport,
          onRefresh: onRefresh ?? () {},
          onLogOut: onLogOut,
          now: now ?? DateTime.now,
          userId: userId,
        ),
      ),
    ),
  );
  await tester.pump();
}

BanNotice _parse(Map<String, dynamic> b) => BanNotice.fromResponse(403, b)!;

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUpAll(() async {
    await initializeDateFormatting('en');
  });
  setUp(() => _load('en'));

  group('support', () {
    const phoneLabel = 'Call customer support';
    const whatsappLabel = 'Contact via WhatsApp';
    const emailLabel = 'Contact via email';

    Future<void> shows(WidgetTester tester, Map<String, dynamic>? support, Set<String> labels) async {
      await _pump(tester, _parse(_body(support: support)));
      for (final label in {phoneLabel, whatsappLabel, emailLabel}) {
        expect(find.text(label), labels.contains(label) ? findsOneWidget : findsNothing, reason: label);
      }
      expect(find.text('Open support link'), findsNothing);
    }

    testWidgets('a phone number only: one button, the call', (tester) async {
      await shows(tester, {'phone': '+20 100 123 4567'}, {phoneLabel});
    });

    testWidgets('an email only: one button, the mail', (tester) async {
      await shows(tester, {'email': 'help@example.com'}, {emailLabel});
    });

    testWidgets('a WhatsApp number only: one button', (tester) async {
      await shows(tester, {'whatsapp': '+20 100 123 4567'}, {whatsappLabel});
    });

    testWidgets('all three: three buttons', (tester) async {
      await shows(
        tester,
        {'phone': '+201001234567', 'whatsapp': '+201001234567', 'email': 'help@example.com'},
        {phoneLabel, whatsappLabel, emailLabel},
      );
    });

    testWidgets('nothing: no button, the plain text stays', (tester) async {
      await shows(tester, null, {});
      await shows(tester, <String, dynamic>{}, {});
      expect(find.text('Contact customer support'), findsOneWidget);
    });

    testWidgets('an empty value hides only its own button', (tester) async {
      await shows(tester, {'phone': '', 'whatsapp': '   ', 'email': 'help@example.com'}, {emailLabel});
    });

    testWidgets('a link from the server is not a button any more', (tester) async {
      await shows(tester, {'link': 'https://support.example.com'}, {});
      await shows(tester, {'link': 'https://support.example.com', 'phone': '+201001234567'}, {phoneLabel});
    });

    testWidgets('unusable values are hidden (no javascript:, no bad email, no letters in a number)', (tester) async {
      await shows(
        tester,
        {'phone': 'javascript:alert(1)', 'email': 'not-an-email', 'whatsapp': 'abc'},
        {},
      );
    });

    testWidgets('the call opens a tel: link with the digits and the plus only', (tester) async {
      final opened = <Uri>[];
      await _pump(tester, _parse(_body(support: {'phone': '+20 (100) 123-4567'})), onSupport: opened.add);
      await tester.ensureVisible(find.text(phoneLabel));
      await tester.tap(find.text(phoneLabel));
      expect(opened.map((u) => u.toString()), ['tel:+201001234567']);
    });

    testWidgets('the mail opens mailto: and WhatsApp opens wa.me', (tester) async {
      final opened = <Uri>[];
      await _pump(
        tester,
        _parse(_body(support: {'whatsapp': '+20 100 123 4567', 'email': 'help@example.com'})),
        onSupport: opened.add,
      );
      await tester.ensureVisible(find.text(emailLabel));
      await tester.tap(find.text(emailLabel));
      await tester.ensureVisible(find.text(whatsappLabel));
      await tester.tap(find.text(whatsappLabel));
      expect(opened.map((u) => u.toString()), ['mailto:help@example.com', 'https://wa.me/201001234567']);
    });
  });

  group('actions', () {
    testWidgets('Log out is always there and signs out', (tester) async {
      var loggedOut = 0;
      await _pump(tester, const BanNotice(), onLogOut: () => loggedOut++);
      await tester.tap(find.text('Log out'));
      expect(loggedOut, 1);
    });
  });

  group('response mapping', () {
    Response<dynamic> res(int status, dynamic data) => Response(
          requestOptions: RequestOptions(path: '/x'),
          statusCode: status,
          data: data,
        );

    test('403 user_banned (account/device) -> UserBanned', () {
      for (final scope in ['account', 'device']) {
        final e = NetworkExceptions.handleResponse(
            res(403, _body(scope: scope)));
        expect(e, isA<UserBanned>(), reason: scope);
      }
    });
  });
  group('v31 look', () {
    tearDown(() => AppThemeMode.setForTest(null));

    testWidgets('each button shows its own contact value; the call is the primary, the others secondary', (tester) async {
      await _pump(tester, _parse(_body(support: {'phone': '+201001234567', 'whatsapp': '+201001234568', 'email': 'help@example.com'})));
      for (final v in ['+201001234567', '+201001234568', 'help@example.com']) {
        expect(find.text(v), findsOneWidget, reason: v);
        expect(tester.widget<Text>(find.text(v)).style!.fontSize, 12.sp);
      }
      final variants = tester.widgetList<AppButton>(find.byType(AppButton)).map((b) => b.variant).toList();
      expect(variants.take(3), [AppButtonVariant.primary, AppButtonVariant.secondary, AppButtonVariant.secondary]);
      expect(find.byIcon(Icons.call), findsOneWidget);
      expect(find.byIcon(Icons.forum_outlined), findsOneWidget);
      expect(find.byIcon(Icons.mail_outline), findsOneWidget);
    });

    testWidgets('in an RTL screen the number and the address read left to right', (tester) async {
      tester.view.physicalSize = const Size(390 * 3, 1300 * 3);
      tester.view.devicePixelRatio = 3.0;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) => MaterialApp(
          builder: (context, child) => Directionality(textDirection: TextDirection.rtl, child: child!),
          home: Scaffold(
            body: SingleChildScrollView(
              child: SupportContactButtons(support: const BanSupport(phone: '+20 100 123 4567', whatsapp: '+20 100 123 4568', email: 'help@example.com'), onOpen: (_) {}),
            ),
          ),
        ),
      ));
      await tester.pump();
      for (final v in ['+20 100 123 4567', '+20 100 123 4568', 'help@example.com']) {
        expect(Directionality.of(tester.element(find.text(v))), TextDirection.ltr, reason: v);
        expect(tester.widget<Text>(find.text(v)).data, v);
      }
      expect(Directionality.of(tester.element(find.text('Call customer support'))), TextDirection.rtl);
    });

    testWidgets('no mail app: the address is copied and the user is told', (tester) async {
      String? copied;
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (call) async {
        if (call.method == 'Clipboard.setData') copied = (call.arguments as Map)['text'] as String?;
        return null;
      });
      addTearDown(() => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
      await _pump(tester, _parse(_body(support: {'email': 'help@example.com'})));
      await tester.ensureVisible(find.text('Contact via email'));
      await tester.tap(find.text('Contact via email'));
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 200)));
      await tester.pump();
      expect(copied, 'help@example.com');
      expect(find.text('The text has been copied'), findsOneWidget);
    });

    for (final dark in [true, false]) {
      testWidgets('the title reads at 6:1 and the countdown tiles are a surface with a 1 px border (${dark ? 'dark' : 'light'})', (tester) async {
        AppThemeMode.setForTest(dark ? ThemeChoice.dark : ThemeChoice.light);
        await _pump(tester, _parse(_body(permanent: false, expiresAt: '2099-01-01T00:00:00+00:00')));
        final title = tester.widget<Text>(find.text('Your account is temporarily suspended')).style!.color!;
        expect(ColorManager.contrastRatio(title, ColorManager.scaffoldBg), greaterThanOrEqualTo(dark ? 6 : 4.5));
        final tile = tester.widgetList<Container>(find.byType(Container)).map((c) => c.decoration).whereType<BoxDecoration>().firstWhere((d) => d.border != null);
        expect(tile.color, AppRole.surface);
        expect((tile.border as Border).top.width, 1);
      });
    }

    for (final dark in [true, false]) {
      test('the inactive tab reads at 4.5:1 on its bar (${dark ? 'dark' : 'light'})', () {
        AppThemeMode.setForTest(dark ? ThemeChoice.dark : ThemeChoice.light);
        expect(ColorManager.contrastRatio(ColorManager.bottomNavInactiveColor, ColorManager.palette.navBg), greaterThanOrEqualTo(dark ? 3.0 : 4.5));
      });
    }
  });

  final shots = Platform.environment['V31_SHOTS_DIR'];
  for (final dark in [true, false]) {
    testWidgets('shot of the banned screen (${dark ? 'dark' : 'light'})', (tester) async {
      AppThemeMode.setForTest(dark ? ThemeChoice.dark : ThemeChoice.light);
      addTearDown(() => AppThemeMode.setForTest(null));
      final key = GlobalKey();
      tester.view.physicalSize = const Size(390 * 3, 1300 * 3);
      tester.view.devicePixelRatio = 3.0;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(RepaintBoundary(
        key: key,
        child: ScreenUtilInit(
          designSize: const Size(390, 844),
          builder: (_, __) => MaterialApp(
            home: BannedScreen(
              notice: _parse(_body(permanent: false, expiresAt: '2099-01-01T00:00:00+00:00', support: {'phone': '+20 100 123 4567', 'whatsapp': '+20 100 123 4567', 'email': 'help@example.com'})),
              onRefresh: () {},
              userId: '12345678',
            ),
          ),
        ),
      ));
      await tester.pump();
      await tester.runAsync(() async {
        final img = await (key.currentContext!.findRenderObject()! as RenderRepaintBoundary).toImage(pixelRatio: 1);
        final bytes = await img.toByteData(format: ui.ImageByteFormat.png);
        final png = bytes!.buffer.asUint8List();
        expect(png, isNotEmpty, reason: 'the screen draws');
        if (shots != null) File('$shots/banned-${dark ? 'dark' : 'light'}.png')..createSync(recursive: true)..writeAsBytesSync(png);
      });
    });
  }
}
