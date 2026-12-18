import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/nav_tab_art.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/layout_looks.dart';
import 'package:general/src/features/layout/view/bars/classic_nav_bar.dart';
import 'package:general/src/features/layout/view/bars/mico_nav_bar.dart';
import 'package:general/src/features/layout/view/bars/palette_nav_bar.dart';
import 'package:general/src/features/layout/view/layout_page.dart';

import '../../support/golden_fonts.dart';

/// The bar of a theme is drawn by a rule, not by a name: a saved value of `layout.bottom_bar` the layout does not know is the one theme bar when an installed feature brought
/// pictures or a palette under that value (a saved choice keeps its bar whatever the theme is called), and the classic bar when nobody did.
void main() {
  const art = {'home': NavTabArt(active: 'assets/none/home_on.webp', inactive: 'assets/none/home_off.webp')};
  const colors = ThemeColors(
    page: Color(0xFFFFFFFF),
    card: Color(0xFFFFFFFF),
    row: Color(0xFFEEEEEE),
    ink: Color(0xFF111111),
    inkMuted: Color(0xFF444444),
    headerTop: Color(0xFF224466),
    headerEnd: Color(0xFFFFFFFF),
    onHeader: Color(0xFFFFFFFF),
    onHeaderIdle: Color(0xFFDDDDDD),
    navBar: Color(0xFF123456),
    navOn: Color(0xFFFEDCBA),
    navOff: Color(0xFF99AABB),
    accent: Color(0xFF224466),
    onAccent: Color(0xFFFFFFFF),
    link: Color(0xFF224466),
    decor: Color(0xFF224466),
  );

  const palette = ThemePalette(light: colors, dark: colors);

  void bringPalette(String id) => lookRegistry.register(LookRegistration<ThemePalette>(point: themesPalettePoint, look: id, value: palette));

  setUpAll(() => loadGoldenFonts(icons: false));
  setUp(() {
    lookRegistry.clear();
    NavTabArts.clear();
    registerLayoutLooks();
  });
  tearDown(() {
    Look.reset();
    lookRegistry.clear();
    NavTabArts.clear();
  });

  NavTab tab(String id, int order) => NavTab(
        id: id,
        order: order,
        labelKey: id,
        pageBuilder: (_) => const SizedBox(),
        iconBuilder: (_, {required active}) => const Icon(Icons.circle),
      );

  Future<void> draw(WidgetTester tester) {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    return tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) => MaterialApp(
          home: LayoutShellScaffold(tabs: [tab('home', 0), tab('me', 1)], index: 0, onTap: (_) {}, body: const SizedBox.expand()),
        ),
      ));
  }

  testWidgets('a value a theme brought pictures for is the theme bar, with those pictures', (tester) async {
    NavTabArts.register('theme_a', art);
    Look.apply({layoutBarPoint: 'theme_a'});
    await draw(tester);
    expect(tester.widget<PaletteNavBar>(find.byType(PaletteNavBar)).art, same(art));
    expect(tester.widget<PaletteNavBar>(find.byType(PaletteNavBar)).currentId, 'home');
    expect(find.byType(ClassicNavBar), findsNothing);
  });

  testWidgets('a value an older theme brought a palette for, and no pictures, is the theme bar too', (tester) async {
    bringPalette('theme_b');
    Look.apply({layoutBarPoint: 'theme_b', themesPalettePoint: 'theme_b'});
    await draw(tester);
    expect(tester.widget<PaletteNavBar>(find.byType(PaletteNavBar)).art, isEmpty);
    expect(tester.widgetList<ColoredBox>(find.byType(ColoredBox)).map((b) => b.color).followedBy(tester
        .widgetList<DecoratedBox>(find.byType(DecoratedBox))
        .map((b) => b.decoration)
        .whereType<BoxDecoration>()
        .map((d) => d.color ?? const Color(0x00000000))), contains(colors.navBar), reason: 'the bar wears the colour of the palette');
  });

  testWidgets('a value nobody brought anything for is the classic bar', (tester) async {
    NavTabArts.register('theme_a', art);
    Look.apply({layoutBarPoint: 'theme_of_a_later_version'});
    await draw(tester);
    expect(find.byType(ClassicNavBar), findsOneWidget);
    expect(find.byType(PaletteNavBar), findsNothing);
  });

  testWidgets('classic stays classic, whatever a theme brought under that word', (tester) async {
    bringPalette(barClassic);
    NavTabArts.register(barClassic, art);
    Look.apply({layoutBarPoint: barClassic});
    await draw(tester);
    expect(find.byType(ClassicNavBar), findsOneWidget);
    expect(find.byType(PaletteNavBar), findsNothing);
  });

  testWidgets('a bar the layout draws itself stays its own, whatever a theme brought under the same value', (tester) async {
    bringPalette(barMico);
    NavTabArts.register(barMico, art);
    Look.apply({layoutBarPoint: barMico, themesPalettePoint: barMico});
    await draw(tester);
    expect(find.byType(MicoNavBar), findsOneWidget);
    expect(find.byType(PaletteNavBar), findsNothing);
    expect(chosenNavBar()!.hidesNewChatButton, isTrue, reason: 'what the chats list asks is the same answer');
  });

  testWidgets('a theme that registers after the first picture still gets its bar', (tester) async {
    Look.apply({layoutBarPoint: 'theme_a'});
    await draw(tester);
    expect(find.byType(ClassicNavBar), findsOneWidget);
    NavTabArts.register('theme_a', art);
    Look.apply({layoutBarPoint: 'theme_a', themesPalettePoint: 'theme_a'});
    await tester.pump();
    expect(find.byType(PaletteNavBar), findsOneWidget);
  });

  testWidgets('with the themes switched off the theme bar goes back to the classic one at once', (tester) async {
    NavTabArts.register('theme_a', art);
    var open = true;
    Look.isOpen = () => open;
    Look.refreshGate();
    Look.apply({layoutBarPoint: 'theme_a'});
    await draw(tester);
    expect(find.byType(PaletteNavBar), findsOneWidget);
    open = false;
    Look.refreshGate();
    await tester.pump();
    expect(find.byType(ClassicNavBar), findsOneWidget);
  });
}
