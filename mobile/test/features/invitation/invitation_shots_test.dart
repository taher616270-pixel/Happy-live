// Not a regression test: a SCREENSHOT TOOL for the invitation screen and its cards, drawn in the panel's colours of one
// identity and one look (light or dark), the way a phone draws them: the app's own theme (`AppLook`, as `app.dart` builds it), the
// design size and text scaling of `app.dart` (400x900) on a 400x900 frame, a 2.75 pixel ratio and soft shadows. A page longer than the
// phone is shot twice: from the top, and scrolled to the end (`_bottom`). It does nothing unless INVITE_SHOTS_DIR (where the PNGs go) and
// INVITE_SHOTS_ROLES_DIR (one `<identity>.json` per identity, `{light: {roles}, dark: {roles}}`) are both set. Optional:
// INVITE_SHOTS_IDS (the identities to shoot, comma separated, default `default,red`), INVITE_SHOTS_BASE_AR (the base's Arabic file,
// `database/i18n/app/ar.json` of the server: the tree has no base file, so without it the dialog's "Submit" stays English) and
// INVITE_SHOTS_LANG (`ar`, the default: right to left with the Arabic words; or `en`: left to right, the keys themselves, which are the English
// source text of the app, and an English rules paragraph as the server sends it to an English reader).

import 'dart:convert';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/data/model/invite_user_model.dart';
import 'package:general/src/features/invitation/presentation/view/invite_bonus_screen.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/invite_commission_card.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/invite_income_card.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/parent_users_screen.dart';

import '../../support/translation_files.dart';
import 'invitation_fakes.dart';

const _coin = 'lib/src/features/wallet/assets/icons/coin.png';

Future<void> _font(String family, String path) async {
  final f = File(path);
  if (!f.existsSync()) return;
  final l = FontLoader(family)..addFont(Future.value(ByteData.view(f.readAsBytesSync().buffer)));
  await l.load();
}

/// What the invitation screen paints its cards on: the page of the look, so a card is judged on its real page.
/// The picture is the card on that page, as big as the card is.
Widget _onItsPage(GlobalKey key, Widget card) => Material(
      type: MaterialType.transparency,
      // Inside the screen a card sits in a scroll view, which gives it all the height it wants: so does this.
      child: SingleChildScrollView(
        child: RepaintBoundary(
          key: key,
          child: Container(
            color: ColorManager.scaffoldBg,
            padding: const EdgeInsets.all(16),
            child: card,
          ),
        ),
      ),
    );

/// The invitees of a server whose commission is not a whole percent (a DECIMAL column answers "2.50"): the rate is printed as it is.
const _decimalInvitees = <InvitationUsersModel>[
  InvitationUsersModel(invitedId: '7316402', name: 'Omar Hassan', userCharge: 250000, parentPercentage: 2.5, date: '2026-10-28', image: ''),
  InvitationUsersModel(invitedId: '5520917', name: 'Mona Adel', userCharge: 48000, parentPercentage: 12.75, date: '2026-10-30', image: ''),
  InvitationUsersModel(invitedId: '9047235', name: 'Karim Fathy', userCharge: 1200, parentPercentage: 0.5, date: '2026-11-02', image: ''),
];

class _Screen {
  const _Screen(
    this.build, {
    this.income = 12500,
    this.percent = 10,
    this.invitees = defaultInvitees,
    this.opensRedeemDialog = false,
    this.scrollsToEnd = false,
  });

  final Widget Function(GlobalKey key) build;

  /// A page longer than the phone: a second picture of it scrolled to its end.
  final bool scrollsToEnd;
  final int income;

  /// The commission rate of the summary, and the rows of the invitees list (none: the list's empty state).
  final num percent;
  final List<InvitationUsersModel> invitees;

  /// Taps "fill in the invitation code" and draws the whole frame: the dialog over the screen.
  final bool opensRedeemDialog;
}

void main() {
  final out = Platform.environment['INVITE_SHOTS_DIR'];
  final rolesDir = Platform.environment['INVITE_SHOTS_ROLES_DIR'];
  final enabled = out != null && out.isNotEmpty && rolesDir != null && rolesDir.isNotEmpty;
  final baseAr = Platform.environment['INVITE_SHOTS_BASE_AR'];
  final ids = (Platform.environment['INVITE_SHOTS_IDS'] ?? 'default,red').split(',').map((e) => e.trim()).where((e) => e.isNotEmpty).toList();
  final lang = (Platform.environment['INVITE_SHOTS_LANG'] ?? 'ar').trim();
  if (lang != 'ar' && lang != 'en') throw ArgumentError.value(lang, 'INVITE_SHOTS_LANG', 'ar or en');
  final english = lang == 'en';
  TestWidgetsFlutterBinding.ensureInitialized();

  late Directory hiveDir;

  setUpAll(() async {
    if (!enabled) return;
    await _font('AppFont', 'C:/Windows/Fonts/arial.ttf');
    await _font('Roboto', 'C:/Windows/Fonts/arial.ttf');
    await _font('MaterialIcons', 'C:/flutter/bin/cache/artifacts/material_fonts/materialicons-regular.otf');
    Directory(out).createSync(recursive: true);
    hiveDir = Directory.systemTemp.createTempSync('invite_shots_hive_');
    Hive.init(hiveDir.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, lang);
    // The base's words first, then every feature's (the server's own, translationsOf): the screen is shot with its own words, as it will read
    // once the one-term table is applied everywhere (the merged map of the app takes the last file that defines a key). English loads no
    // words at all: the key of a text is its English source, which is what an English reader sees.
    final words = english
        ? <String, dynamic>{}
        : <String, dynamic>{
            if (baseAr != null && baseAr.isNotEmpty) ...jsonDecode(File(baseAr).readAsStringSync()) as Map<String, dynamic>,
            ...translationsOf('ar'),
          };
    Localization.load(Locale(lang), translations: Translations(words));
  });

  tearDownAll(() async {
    if (!enabled) return;
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // The temp folder is the OS's to clean.
    }
  });

  final screens = <String, _Screen>{
    'invite_screen': _Screen((key) => RepaintBoundary(key: key, child: const InviteBonusScreen()), scrollsToEnd: true),
    'invite_screen_empty': _Screen((key) => RepaintBoundary(key: key, child: const InviteBonusScreen()), income: 0, scrollsToEnd: true),
    'invitees_list': _Screen((key) => RepaintBoundary(key: key, child: const ParentUsersScreen())),
    'invitees_list_decimal': _Screen((key) => RepaintBoundary(key: key, child: const ParentUsersScreen()), invitees: _decimalInvitees),
    'invitees_list_empty': _Screen((key) => RepaintBoundary(key: key, child: const ParentUsersScreen()), invitees: const []),
    'commission_card': _Screen((key) => _onItsPage(key, InviteCommissionCard(onShare: () async {}))),
    'commission_card_decimal': _Screen((key) => _onItsPage(key, InviteCommissionCard(onShare: () async {})), percent: 2.5),
    'income_card': _Screen((key) => _onItsPage(key, const InviteIncomeCard())),
    'income_card_empty': _Screen((key) => _onItsPage(key, const InviteIncomeCard()), income: 0),
    'redeem_dialog': _Screen((key) => const InviteBonusScreen(), opensRedeemDialog: true),
  };

  for (final id in ids) {
    for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
      for (final s in screens.entries) {
        final name = '${id}_${look == ThemeChoice.dark ? 'dark' : 'light'}_${s.key}';
        testWidgets(name, (tester) async {
          if (!enabled) return;
          // The test engine paints a shadow as a hard black outline unless this is off; a phone paints it soft. The framework
          // checks the flag after every test, so it is restored before this one ends.
          debugDisableShadows = false;
          try {
            final roles = jsonDecode(File('$rolesDir/$id.json').readAsStringSync()) as Map<String, dynamic>;
            PanelColors.install({'version': id, 'light': roles['light'], 'dark': roles['dark']});
            AppThemeMode.setForTest(look);
            addTearDown(() => AppThemeMode.setForTest(null));
            final me = <String, dynamic>{'id': 482913, 'name': 'Dina'};
            MyDataModel.fromJson(me);
            addTearDown(() => MyDataModel.getInstance().clearInstance());
            Places.register(
              'wallet.coin_icon',
              PlaceEntry(id: 'coin', feature: 'wallet', data: {
                'build': (Map<String, Object?> args) => Image.asset(
                      _coin,
                      width: (args['size'] as num?)?.toDouble(),
                      height: (args['size'] as num?)?.toDouble(),
                    ),
              }),
            );
            await registerFakeInvitation(
              income: s.value.income,
              rules: english ? inviteRulesTextEn : inviteRulesText,
              commissionPercent: s.value.percent,
              invitees: s.value.invitees,
            );
            addTearDown(di.reset);

            const ratio = 2.75;
            tester.view.physicalSize = const Size(400, 900) * ratio;
            tester.view.devicePixelRatio = ratio;
            addTearDown(tester.view.reset);
            final key = GlobalKey();
            final app = ScreenUtilInit(
              designSize: const Size(400, 900),
              minTextAdapt: true,
              splitScreenMode: true,
              useInheritedMediaQuery: true,
              enableScaleText: () => true,
              builder: (_, __) => AppLook(
                builder: (context, look) => MaterialApp(
                  debugShowCheckedModeBanner: false,
                  theme: look.theme,
                  darkTheme: look.theme,
                  themeMode: look.themeMode,
                  builder: (ctx, w) => Directionality(textDirection: english ? TextDirection.ltr : TextDirection.rtl, child: w!),
                  home: s.value.build(key),
                ),
              ),
            );
            await tester.pumpWidget(s.value.opensRedeemDialog ? RepaintBoundary(key: key, child: app) : app);
            for (var i = 0; i < 4; i++) {
              await tester.pump(const Duration(milliseconds: 100));
            }
            // An asset picture is decoded off the test clock: without this the coin is not on the frame yet.
            await tester.runAsync(() => precacheImage(const AssetImage(_coin), tester.element(find.byType(Material).first)));
            await tester.pump(const Duration(milliseconds: 100));
            if (s.value.opensRedeemDialog) {
              await tester.tap(find.byIcon(Icons.edit_outlined));
              for (var i = 0; i < 4; i++) {
                await tester.pump(const Duration(milliseconds: 100));
              }
            }
            Future<void> capture(String file) => tester.runAsync(() async {
                  final boundary = key.currentContext!.findRenderObject()! as RenderRepaintBoundary;
                  final img = await boundary.toImage(pixelRatio: ratio);
                  final bytes = (await img.toByteData(format: ui.ImageByteFormat.png))!;
                  File('$out/$file.png').writeAsBytesSync(bytes.buffer.asUint8List());
                });
            await capture(name);
            if (s.value.scrollsToEnd) {
              await tester.drag(find.byType(SingleChildScrollView).first, const Offset(0, -3000));
              for (var i = 0; i < 4; i++) {
                await tester.pump(const Duration(milliseconds: 100));
              }
              await capture('${name}_bottom');
            }
            await tester.pumpWidget(const SizedBox());
          } finally {
            debugDisableShadows = true;
          }
        });
      }
    }
  }
}
