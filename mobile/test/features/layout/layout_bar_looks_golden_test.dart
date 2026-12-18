
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';
import '../../support/golden_fonts.dart';
import 'package:general/src/features/layout/view/layout_page.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/layout/layout_looks.dart';

/// The four bottom bars of `layout.bottom_bar` (classic, icons_only, compact, floating) as pixels: light and dark, Arabic and English,
/// text x1.0 and x1.3, a 360 and a 390 wide phone. Zero tolerance. The goldens were recorded on the code before the bars moved to the
/// layout feature, so a green run proves the move changed no pixel.
///
/// Refresh after an intended change: flutter test test/features/layout/layout_bar_looks_golden_test.dart --update-goldens

NavTab _tab(String id, int order, String label, IconData icon) => NavTab(
      id: id,
      order: order,
      labelKey: label,
      pageBuilder: (_) => const SizedBox(),
      prominent: id == 'reels',
      iconBuilder: (_, {required active}) => Icon(icon, size: 26, color: active ? AppRole.accent : AppRole.textSecondary),
    );

List<NavTab> _tabs(bool rtl) {
  final l = rtl ? ['الرئيسية', 'اللحظات', 'الفيديوهات', 'الدردشة', 'أنا'] : ['Home', 'Moments', 'Reels', 'Chat', 'Me'];
  return [
    _tab('home', 0, l[0], Icons.home_rounded),
    _tab('moment', 1, l[1], Icons.camera_alt),
    _tab('reels', 2, l[2], Icons.play_circle),
    _tab('chat', 3, l[3], Icons.chat),
    _tab('me', 100, l[4], Icons.person),
  ];
}

Widget _shell(String look, List<NavTab> tabs, int index) {
  Look.apply(look == 'classic' ? const {} : {layoutBarPoint: look});
  return LayoutShellScaffold(tabs: tabs, index: index, onTap: (_) {}, body: const SizedBox.expand());
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUpAll(() async {
    await loadGoldenFonts();
  });
  setUp(registerLayoutLooks);
  tearDown(Look.reset);

  for (final look in const ['classic', 'icons_only', 'compact', 'floating', 'mico']) {
    for (final mode in [ThemeChoice.light, ThemeChoice.dark]) {
      for (final rtl in const [false, true]) {
        for (final scale in const [1.0, 1.3]) {
          for (final width in const [360.0, 390.0]) {
            final name = 'bar_${look}_${mode.name}_${rtl ? 'ar' : 'en'}_x${scale == 1.0 ? '10' : '13'}_${width.toInt()}';
            testWidgets(name, (tester) async {
              addTearDown(() => AppThemeMode.setForTest(null));
              AppThemeMode.setForTest(mode);
              tester.view.physicalSize = Size(width, 220);
              tester.view.devicePixelRatio = 1;
              addTearDown(tester.view.reset);
              await tester.pumpWidget(ScreenUtilInit(
                designSize: const Size(390, 220),
                builder: (_, __) => MaterialApp(
                  debugShowCheckedModeBanner: false,
                  theme: goldenTheme(LightTheme.theme),
                  builder: (c, w) => MediaQuery(
                    data: MediaQuery.of(c).copyWith(textScaler: TextScaler.linear(scale)),
                    child: Directionality(textDirection: rtl ? TextDirection.rtl : TextDirection.ltr, child: w!),
                  ),
                  home: _shell(look, _tabs(rtl), 2),
                ),
              ));
              await tester.pump(const Duration(milliseconds: 300));
              await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/bars/$name.png'));
            });
          }
        }
      }
    }
  }
}
