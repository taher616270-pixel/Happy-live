import 'dart:convert';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter/rendering.dart';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/setting/presentation/account_setting/view/account_setting_page.dart';

/// Account settings with the server's word on how the account signs in (`GET account/links`): the email and number masked
/// first, the password change only when the server says it can be changed, and ONE "link" row that opens every sign-in the
/// server offers and the account does not hold yet. A sign-in the server does not list (closed) is not shown anywhere.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = await Directory.systemTemp.createTemp('appgo_account_links_test');
    Hive.init('${hiveDir.path}/hive');
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // left for the OS temp cleanup
    }
  });

  setUp(() {
    accountBindEntries.clear();
    accountLinksSources.clear();
    AppThemeMode.setForTest(ThemeChoice.light);
  });
  tearDown(() {
    accountBindEntries.clear();
    accountLinksSources.clear();
    AppThemeMode.setForTest(null);
  });

  Map<String, dynamic> json({
    String? email = 'ta•••@example.com',
    String? phone,
    bool google = false,
    bool facebook = false,
    bool canChange = true,
    bool facebookOpen = false,
  }) =>
      {
        'email': {'bound': email != null, 'hint': email},
        'methods': [
          {'type': 'google', 'bound': google, 'hint': null},
          {'type': 'phone_pass', 'bound': phone != null, 'hint': phone},
          if (facebookOpen) {'type': 'facebook', 'bound': facebook, 'hint': null},
        ],
        'password': {'by_email': email != null, 'by_phone': phone != null, 'can_change': canChange},
      };

  var binds = <String>[];

  void register(Future<AccountLinks?> Function() load) {
    accountLinksSources.register(AccountLinksSource(
      id: 'links',
      order: 1,
      sectionTitleKey: 'Your account is linked to:',
      linkTitleKey: 'Link another sign-in',
      load: load,
      identityRows: (links) => [
        if (links.hintOf('email') != null) AccountIdentityRow(titleKey: 'Email', hint: links.hintOf('email')!, icon: Icons.mail_outline_rounded),
        if (links.hintOf('phone_pass') != null) AccountIdentityRow(titleKey: 'Phone number', hint: links.hintOf('phone_pass')!, icon: Icons.phone_outlined),
      ],
    ));
    accountBindEntries
      ..register(AccountBindEntry(
        id: 'password',
        order: 10,
        titleKey: 'Change password',
        iconAsset: '',
        icon: Icons.lock_outline_rounded,
        isAction: true,
        availableWhen: (links) => links?.canChangePassword ?? false,
        isBound: () => false,
        bind: (_) async => const AccountBindResult.done(),
      ))
      ..register(AccountBindEntry(
        id: 'google',
        order: 20,
        type: 'google',
        titleKey: 'Google Account',
        iconAsset: 'no/such/logo.png',
        isBound: () => false,
        bind: (_) async {
          binds.add('google');
          return const AccountBindResult.done('linked');
        },
      ))
      ..register(AccountBindEntry(
        id: 'facebook',
        order: 30,
        type: 'facebook',
        titleKey: 'Facebook Account',
        iconAsset: '',
        icon: Icons.facebook,
        isBound: () => false,
        bind: (_) async {
          binds.add('facebook');
          return const AccountBindResult.done();
        },
      ))
      ..register(AccountBindEntry(
        id: 'phone',
        order: 40,
        type: 'phone_pass',
        titleKey: 'Bind phone number',
        iconAsset: '',
        icon: Icons.phone_rounded,
        subtitleFor: (_) => 'Add a number',
        isBound: () => false,
        bind: (_) async {
          binds.add('phone');
          return const AccountBindResult.done();
        },
      ));
  }

  Widget app() => ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) => MaterialApp(navigatorKey: navKey, home: const AccountSettingPage()),
      );

  Future<void> open(WidgetTester tester) async {
    binds = [];
    // a fresh page each time: the old one holds the source it found when it opened
    await tester.pumpWidget(const SizedBox());
    await tester.pumpWidget(app());
    await tester.pump();
    await tester.pump();
  }

  group('AccountLinks.fromJson', () {
    test('reads the hints, the open methods with their state, and whether the password can change', () {
      final links = AccountLinks.fromJson(json(phone: '+20•••••••78', google: true, facebookOpen: true));
      expect(links.hintOf('email'), 'ta•••@example.com');
      expect(links.hintOf('phone_pass'), '+20•••••••78');
      expect(links.isBound('google'), isTrue);
      expect(links.isBound('phone_pass'), isTrue);
      expect(links.isOpen('facebook'), isTrue);
      expect(links.isBound('facebook'), isFalse);
      expect(links.canChangePassword, isTrue);
    });

    test('a method the server does not list is closed, and no hint is read from an account without the email or number', () {
      final links = AccountLinks.fromJson(json(email: null, canChange: false));
      expect(links.hintOf('email'), isNull);
      expect(links.hintOf('phone_pass'), isNull);
      expect(links.isOpen('facebook'), isFalse);
      expect(links.canChangePassword, isFalse);
    });
  });

  testWidgets('the email and the number come first, masked, as the server sends them', (tester) async {
    register(() async => AccountLinks.fromJson(json(phone: '+20•••••••78')));
    await open(tester);

    expect(find.text('Your account is linked to:'), findsOneWidget);
    expect(find.text('\u202Ata•••@example.com\u202C'), findsOneWidget);
    expect(find.text('\u202A+20•••••••78\u202C'), findsOneWidget);
    expect(tester.getTopLeft(find.text('Your account is linked to:')).dy, lessThan(tester.getTopLeft(find.byKey(const ValueKey('account_bind_password'))).dy));
  });

  testWidgets('the password row shows only when the server says it can be changed', (tester) async {
    register(() async => AccountLinks.fromJson(json(canChange: false)));
    await open(tester);
    expect(find.byKey(const ValueKey('account_bind_password')), findsNothing);

    accountBindEntries.clear();
    accountLinksSources.clear();
    register(() async => AccountLinks.fromJson(json(canChange: true)));
    await open(tester);
    expect(find.byKey(const ValueKey('account_bind_password')), findsOneWidget);
  });

  testWidgets('one link row opens a sheet with the open sign-ins the account does not hold; a closed one is not there', (tester) async {
    register(() async => AccountLinks.fromJson(json(phone: '+20•••••••78')));
    await open(tester);

    expect(find.byKey(const ValueKey('account_link_row')), findsOneWidget);
    // only ONE row of the kind, not a row per sign-in
    expect(find.byKey(const ValueKey('account_bind_google')), findsNothing);

    await tester.tap(find.byKey(const ValueKey('account_link_row')));
    await tester.pumpAndSettle();

    expect(find.byKey(const ValueKey('account_link_google')), findsOneWidget);
    // facebook is closed on the server (not listed) and the phone is already held: neither is offered
    expect(find.byKey(const ValueKey('account_link_facebook')), findsNothing);
    expect(find.byKey(const ValueKey('account_link_phone')), findsNothing);
  });

  testWidgets('every open sign-in is offered when the account holds none, each with its own icon', (tester) async {
    register(() async => AccountLinks.fromJson(json(email: null, canChange: false, facebookOpen: true)));
    await open(tester);

    await tester.tap(find.byKey(const ValueKey('account_link_row')));
    await tester.pumpAndSettle();

    for (final id in ['google', 'facebook', 'phone']) {
      expect(find.byKey(ValueKey('account_link_$id')), findsOneWidget, reason: id);
    }
    expect(find.byIcon(Icons.facebook), findsWidgets);
    // the number row says what linking it gives
    expect(find.text('Add a number'), findsOneWidget);
  });

  testWidgets('after a sign-in is linked the screen reads it at once and the link row follows the server', (tester) async {
    var google = false;
    register(() async => AccountLinks.fromJson(json(google: google, phone: '+20•••••••78')));
    await open(tester);

    await tester.tap(find.byKey(const ValueKey('account_link_row')));
    await tester.pumpAndSettle();
    google = true; // what the server will say from now on
    await tester.tap(find.byKey(const ValueKey('account_link_google')));
    await tester.pumpAndSettle();

    expect(binds, ['google']);
    // nothing is left to link (the phone is held, facebook is closed): the link row is gone
    expect(find.byKey(const ValueKey('account_link_row')), findsNothing);
  });

  final out = Platform.environment['ACCOUNT_SHOTS_DIR'];
  final arFiles = (Platform.environment['I18N_AR_FILES'] ?? '').split(';').where((f) => f.isNotEmpty).toList();

  // ACCOUNT_SHOTS_DIR + I18N_AR_FILES (the server's ar.json first, then each feature's) turn this into the screenshot tool for the designer.
  // Without them it still draws the page and its sheet, right to left, in both looks, and writes nothing.
  testWidgets('screenshots, Arabic, light and dark', (tester) async {
    final map = <String, dynamic>{};
    for (final f in arFiles) {
      map.addAll(jsonDecode(File(f).readAsStringSync()) as Map<String, dynamic>);
    }
    Localization.load(const Locale('ar'), translations: Translations(map));
    await tester.runAsync(() async {
      await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'ar');
      await _font('AppFont', 'C:/Windows/Fonts/arial.ttf');
      await _font('MaterialIcons', 'E:/DevTools/flutter/bin/cache/artifacts/material_fonts/materialicons-regular.otf');
    });
    final write = out != null && out.isNotEmpty;
    if (write) Directory(out).createSync(recursive: true);
    register(() async => AccountLinks.fromJson(json(phone: '+20•••••••78', canChange: true)));

    Future<void> shoot(String name, ThemeChoice look, {bool sheet = false}) async {
      AppThemeMode.setForTest(look);
      tester.view.physicalSize = const Size(390, 760) * 2;
      tester.view.devicePixelRatio = 2;
      addTearDown(tester.view.reset);
      final key = GlobalKey();
      await tester.pumpWidget(const SizedBox());
      await tester.pumpWidget(RepaintBoundary(
        key: key,
        child: ScreenUtilInit(
          designSize: const Size(390, 844),
          builder: (_, __) => MaterialApp(
            navigatorKey: navKey,
            debugShowCheckedModeBanner: false,
            theme: ThemeData(fontFamily: 'AppFont', brightness: look == ThemeChoice.dark ? Brightness.dark : Brightness.light),
            builder: (ctx, w) => Directionality(textDirection: TextDirection.rtl, child: w!),
            home: const AccountSettingPage(),
          ),
        ),
      ));
      await tester.pumpAndSettle();
      if (sheet) {
        await tester.tap(find.byKey(const ValueKey('account_link_row')));
        await tester.pumpAndSettle();
      }
      await tester.runAsync(() async {
        final boundary = key.currentContext!.findRenderObject()! as RenderRepaintBoundary;
        final img = await boundary.toImage(pixelRatio: 1);
        final bytes = (await img.toByteData(format: ui.ImageByteFormat.png))!;
        expect(bytes.lengthInBytes, greaterThan(0), reason: '$name draws');
        if (write) File('$out/$name.png').writeAsBytesSync(bytes.buffer.asUint8List());
      });
    }

    for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
      final tag = look == ThemeChoice.dark ? 'dark' : 'light';
      await shoot('account_links_$tag', look);
      await shoot('account_links_sheet_$tag', look, sheet: true);
    }
  });

  testWidgets('a server that cannot answer leaves the screen on what the features say themselves', (tester) async {
    register(() async => null);
    await open(tester);

    // the card says it could not read the account (a row that asks again), it does not vanish
    expect(find.text('Your account is linked to:'), findsOneWidget);
    expect(find.byKey(const ValueKey('account_links_retry')), findsOneWidget);
    // with no word from the server every entry that is not an action stays offered
    expect(find.byKey(const ValueKey('account_link_row')), findsOneWidget);
  });
}

Future<void> _font(String family, String path) async {
  final f = File(path);
  if (!f.existsSync()) return;
  final l = FontLoader(family)..addFont(Future.value(ByteData.view(f.readAsBytesSync().buffer)));
  await l.load();
}
