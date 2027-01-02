// The invitation screens paint from the roles of the look in force and from nothing else: the page is the look's page, the cards are its
// surface, the hero card is its accent in the accent's own ink, the buttons are the kit's. A buyer whose colour is red gets a red hero card
// in the light look and in the dark one (the screen used to be gold and dark in both looks, whatever the buyer chose).

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/presentation/view/invite_bonus_screen.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/invite_commission_card.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/parent_users_screen.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/user_info_card.dart';

import 'invitation_fakes.dart';

/// A buyer who chose red: the primary of both looks. Every other role stays what the bundled colours say.
const _red = <String, Object>{
  'version': 'red',
  'light': {'primary': '#DC2626', 'on_primary': '#FFFFFF', 'primary_edge': '#DC2626'},
  'dark': {'primary': '#E76C6C', 'on_primary': '#0B1221', 'primary_edge': '#E76C6C'},
};

const _looks = {ThemeChoice.light: Brightness.light, ThemeChoice.dark: Brightness.dark};

void main() {
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = Directory.systemTemp.createTempSync('invite_colors_hive_');
    Hive.init(hiveDir.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'ar');
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // The temp folder is the OS's to clean.
    }
  });

  Future<void> pump(WidgetTester tester, Widget home, {required ThemeChoice look, Map<String, Object>? identity, int income = 12500}) async {
    if (identity != null) PanelColors.install(identity);
    AppThemeMode.setForTest(look);
    addTearDown(() => AppThemeMode.setForTest(null));
    MyDataModel.fromJson(const <String, dynamic>{'id': 482913, 'name': 'Dina'});
    addTearDown(() => MyDataModel.getInstance().clearInstance());
    Places.register(
      'wallet.coin_icon',
      PlaceEntry(id: 'coin', feature: 'wallet', data: {
        'build': (Map<String, Object?> args) => SizedBox(width: (args['size'] as num?)?.toDouble(), height: (args['size'] as num?)?.toDouble()),
      }),
    );
    await registerFakeInvitation(income: income);
    addTearDown(di.reset);
    tester.view.physicalSize = const Size(375, 1500);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 1500),
      builder: (_, __) => MaterialApp(
        theme: LightTheme.theme,
        builder: (ctx, w) => Directionality(textDirection: TextDirection.rtl, child: w!),
        home: home,
      ),
    ));
    for (var i = 0; i < 4; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  Finder filled(Finder within, Color color) => find.descendant(
        of: within,
        matching: find.byWidgetPredicate((w) => w is Container && w.decoration is BoxDecoration && (w.decoration as BoxDecoration).color == color),
      );

  test('the buyer\'s red is not the bundled primary, in either look', () {
    final bundledLight = PanelColors.of(Brightness.light).primary;
    final bundledDark = PanelColors.of(Brightness.dark).primary;
    PanelColors.install(_red);
    expect(PanelColors.of(Brightness.light).primary, isNot(bundledLight));
    expect(PanelColors.of(Brightness.dark).primary, isNot(bundledDark));
    expect(PanelColors.of(Brightness.light).primary, const Color(0xFFDC2626));
    expect(PanelColors.of(Brightness.dark).primary, const Color(0xFFE76C6C));
  });

  for (final identity in <String, Map<String, Object>?>{'bundled colours': null, 'a red buyer': _red}.entries) {
    for (final look in _looks.entries) {
      final where = '${identity.key}, ${look.key.name} look';

      testWidgets('the invite screen takes its page, cards, hero and buttons from the roles of the look ($where)', (tester) async {
        await pump(tester, const InviteBonusScreen(), look: look.key, identity: identity.value);

        expect(tester.widget<Scaffold>(find.byType(Scaffold).first).backgroundColor, ColorManager.scaffoldBg, reason: 'the page is the look\'s page');

        // The hero card is the accent, whatever the buyer chose, and everything on it is the accent's own ink.
        final accent = PanelColors.of(look.value).primary;
        expect(AppRole.accent, accent, reason: 'the accent in force is the identity\'s primary');
        final hero = filled(find.byType(InviteCommissionCard), AppRole.accent);
        expect(hero, findsOneWidget, reason: 'the commission card is filled with the accent');
        final inkOnHero = tester.widgetList<Text>(find.descendant(of: hero, matching: find.byType(Text))).toList();
        expect(inkOnHero, isNotEmpty);
        for (final t in inkOnHero) {
          final onAButton = find.ancestor(of: find.byWidget(t), matching: find.byType(ElevatedButton)).evaluate().isNotEmpty;
          expect(t.style?.color, onAButton ? AppRole.accent : AppRole.onAccent, reason: '"${t.data}" on the hero card');
        }

        // The other three cards are the kit's card: the look's surface and border.
        final cards = find.byType(AppCard);
        expect(cards, findsNWidgets(3));
        for (final card in tester.widgetList<AppCard>(cards)) {
          final surface = tester.widget<Container>(find.descendant(of: find.byWidget(card), matching: find.byType(Container)).first);
          final decoration = surface.decoration! as BoxDecoration;
          expect(decoration.color, AppRole.surface);
          expect(decoration.border, Border.all(color: AppRole.border));
        }

        // Extract and watch are the kit's primary button.
        final buttons = tester.widgetList<AppButton>(find.byType(AppButton)).toList();
        expect(buttons, hasLength(2));
        expect(buttons.map((b) => b.variant), everyElement(AppButtonVariant.primary));
      });

      testWidgets('a coin amount keeps the coin\'s gold where gold reads on the card, and reads at 3:1 everywhere ($where)', (tester) async {
        await pump(tester, const InviteBonusScreen(), look: look.key, identity: identity.value);

        for (final amount in ['12500']) {
          final ink = tester.widget<Text>(find.text(amount)).style!.color!;
          expect(ColorManager.contrastRatio(ink, AppRole.surface), greaterThanOrEqualTo(3), reason: 'the amount $amount, ink $ink on ${AppRole.surface}');
          if (ColorManager.contrastRatio(AppRole.gold, AppRole.surface) >= 3) {
            expect(ink, AppRole.gold, reason: 'gold reads on this card, so the amount is gold');
          }
        }
      });

      testWidgets('the extract button is the kit\'s disabled primary when there is nothing to extract ($where)', (tester) async {
        await pump(tester, const InviteBonusScreen(), look: look.key, identity: identity.value, income: 0);

        final buttons = tester.widgetList<AppButton>(find.byType(AppButton)).toList();
        expect(buttons, hasLength(2), reason: 'extract and watch');
        expect(buttons.first.variant, AppButtonVariant.primary);
        expect(buttons.first.onPressed, isNull);
        expect(find.descendant(of: find.byType(AppCard), matching: find.byType(AppDivider)), findsNothing);
      });

      testWidgets('the redeem dialog\'s submit is the kit\'s primary button ($where)', (tester) async {
        await pump(tester, const InviteBonusScreen(), look: look.key, identity: identity.value);

        await tester.tap(find.byIcon(Icons.edit_outlined));
        for (var i = 0; i < 4; i++) {
          await tester.pump(const Duration(milliseconds: 100));
        }
        final submit = find.descendant(of: find.byType(AppDialog), matching: find.byType(AppButton));
        expect(submit, findsOneWidget);
        expect(tester.widget<AppButton>(submit).variant, AppButtonVariant.primary);
      });

      testWidgets('the invitees list draws each invitee\'s edge in the border role ($where)', (tester) async {
        await pump(tester, const ParentUsersScreen(), look: look.key, identity: identity.value);

        final cards = find.byType(UserDetailsForParent);
        expect(cards, findsNWidgets(3));
        for (final card in tester.widgetList<UserDetailsForParent>(cards)) {
          final edge = tester
              .widgetList<Container>(find.descendant(of: find.byWidget(card), matching: find.byType(Container)))
              .map((c) => c.decoration)
              .whereType<BoxDecoration>()
              .map((d) => d.border)
              .whereType<Border>()
              .first;
          expect(edge.top.color, AppRole.border);
        }
      });
    }
  }
}
