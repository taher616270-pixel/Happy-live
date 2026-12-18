// A sheet opened over a scene (a room, a live room, a reel) is the scene's dark sheet in the light look; over a page it is what it was. Pictures:
//   flutter test test/core/ui/app_bottom_sheet_scene_test.dart --update-goldens
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/index.dart';

import '../../support/golden_fonts.dart';
import 'identity_roles.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  final roles = loadIdentities()['default']!;

  setUpAll(() async {
    await loadGoldenFonts();
  });

  tearDown(() {
    AppThemeMode.setForTest(null);
    Look.reset();
    lookRegistry.clear();
  });

  /// The sheet's own box: the one with the rounded top corners.
  BoxDecoration sheetBox(WidgetTester tester) => tester
      .widgetList<Container>(find.descendant(of: find.byType(AppBottomSheet), matching: find.byType(Container)))
      .map((c) => c.decoration)
      .whereType<BoxDecoration>()
      .firstWhere((d) => d.borderRadius is BorderRadius && d.color != null && (d.borderRadius! as BorderRadius).topLeft.x > 5);

  Future<void> close(WidgetTester tester) async {
    Navigator.of(tester.element(find.byType(AppBottomSheet))).pop();
    await tester.pump(const Duration(milliseconds: 500));
  }

  Future<void> open(WidgetTester tester, {required bool scene, bool screenScene = false, GlobalKey? shot}) async {
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (_) async => null);
    addTearDown(() => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
    PanelColors.install({'light': roles['light'], 'dark': roles['dark']});
    AppThemeMode.setForTest(ThemeChoice.light);
    tester.view.physicalSize = const Size(360, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final navigator = GlobalKey<NavigatorState>();
    Widget page(BuildContext context) => Scaffold(
          backgroundColor: scene ? const Color(0xFF3A2A4A) : ColorManager.scaffoldBg,
          body: Center(
            child: TextButton(
              key: const ValueKey('open'),
              // [screenScene]: the sheet is opened with the root navigator's context, which is above the scene, as the games list is from a web page.
              onPressed: () => showAppBottomSheet<void>(
                screenScene ? navigator.currentContext! : context,
                title: 'Games',
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  // Built with the sheet, as a feature's own widget is: the roles are read then.
                  child: Builder(builder: (_) => Text('Pick a game', key: const ValueKey('ink'), style: TextStyle(fontFamily: 'AppFont', color: AppRole.textPrimary))),
                ),
              ),
              child: const Text('open'),
            ),
          ),
        );
    await tester.pumpWidget(RepaintBoundary(
      key: shot,
      child: ScreenUtilInit(
        designSize: const Size(360, 640),
        builder: (_, __) => MaterialApp(
          navigatorKey: navigator,
          debugShowCheckedModeBanner: false,
          theme: goldenTheme(ThemeData(fontFamily: 'AppFont')),
          home: scene ? AppScene(screen: screenScene, child: Builder(builder: page)) : Builder(builder: page),
        ),
      ),
    ));
    await tester.tap(find.byKey(const ValueKey('open')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));
  }

  testWidgets('light look, over a scene: the sheet is the scene surface and its ink reads on it', (tester) async {
    final shot = GlobalKey();
    await open(tester, scene: true, shot: shot);
    expect(sheetBox(tester).color, SheetSceneSpec.base.fill);
    final ink = tester.widget<Text>(find.byKey(const ValueKey('ink'))).style!.color!;
    expect(ColorManager.contrastRatio(ink, SheetSceneSpec.base.fill), greaterThanOrEqualTo(4.5));
    await expectLater(find.byKey(shot), matchesGoldenFile('goldens/app_bottom_sheet_scene/over_scene_light.png'));
    await close(tester);
  });

  testWidgets('light look, over a page: the sheet is the page surface, as it was', (tester) async {
    final shot = GlobalKey();
    await open(tester, scene: false, shot: shot);
    expect(sheetBox(tester).color, AppRole.surface);
    expect(sheetBox(tester).color, isNot(SheetSceneSpec.base.fill));
    await expectLater(find.byKey(shot), matchesGoldenFile('goldens/app_bottom_sheet_scene/over_page_light.png'));
    await close(tester);
  });

  testWidgets('a scene that is a screen: a sheet opened with a context above it is still the scene sheet', (tester) async {
    await open(tester, scene: true, screenScene: true);
    expect(sheetBox(tester).color, SheetSceneSpec.base.fill);
    await close(tester);
  });

  testWidgets('a scene that is a screen but not the top route does not make a sheet dark', (tester) async {
    await open(tester, scene: true, screenScene: true);
    await close(tester);
    Navigator.of(tester.element(find.byKey(const ValueKey('open')))).push(MaterialPageRoute<void>(builder: (_) => const Scaffold(body: SizedBox(key: ValueKey('other')))));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));
    expect(AppScene.over(tester.element(find.byKey(const ValueKey('other')))), isFalse);
  });

  testWidgets('after the scene sheet closes, the roles are the user\'s look again', (tester) async {
    await open(tester, scene: true);
    expect(AppThemeMode.brightness, Brightness.dark);
    await close(tester);
    expect(AppThemeMode.brightness, Brightness.light);
  });

  testWidgets('a theme look gives its own values: surface, radius, barrier, no handle, no header', (tester) async {
    const mico = SheetSceneSpec(surface: Color(0xFA020101), radius: 12, barrier: Color(0x00000000), handle: false, header: false);
    lookRegistry.register(const LookRegistration<SheetSceneSpec>(point: sheetScenePoint, look: 'mico', value: mico));
    Look.apply({sheetScenePoint: 'mico'});
    await open(tester, scene: true);
    final box = sheetBox(tester);
    expect(box.color, mico.fill);
    expect((box.borderRadius! as BorderRadius).topLeft.x, 12);
    expect(find.text('Games'), findsNothing, reason: 'the content carries its own section title');
    expect(ModalRoute.of(tester.element(find.byType(AppBottomSheet)))!.barrierColor, const Color(0x00000000));
    await close(tester);
  });

  testWidgets('a context with no navigator: the sheet throws and the roles stay the look of the user', (tester) async {
    PanelColors.install({'light': roles['light'], 'dark': roles['dark']});
    AppThemeMode.setForTest(ThemeChoice.light);
    late BuildContext orphan;
    await tester.pumpWidget(Directionality(
      textDirection: TextDirection.ltr,
      child: AppScene(child: Builder(builder: (c) {
        orphan = c;
        return const SizedBox();
      })),
    ));
    expect(() => showAppBottomSheet<void>(orphan, child: const SizedBox()), throwsA(anything));
    expect(AppThemeMode.brightness, Brightness.light);
    expect(isDialogOpen, isFalse);
  });

  testWidgets('a sheet opened from inside a bare sheet over a scene is the scene sheet too', (tester) async {
    final navigator = GlobalKey<NavigatorState>();
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (_) async => null);
    addTearDown(() => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
    PanelColors.install({'light': roles['light'], 'dark': roles['dark']});
    AppThemeMode.setForTest(ThemeChoice.light);
    tester.view.physicalSize = const Size(360, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(360, 640),
      builder: (_, __) => MaterialApp(
        navigatorKey: navigator,
        theme: goldenTheme(ThemeData(fontFamily: 'AppFont')),
        // not a screen scene: only the mark above this context makes the first sheet a scene one
        home: AppScene(
          child: Builder(
            builder: (context) => TextButton(
              key: const ValueKey('open'),
              onPressed: () => showAppBottomSheet<void>(
                context,
                bare: true,
                child: Builder(
                  builder: (inner) => TextButton(
                    key: const ValueKey('open_inner'),
                    onPressed: () => showAppBottomSheet<void>(inner, title: 'Inner', child: const SizedBox(height: 40)),
                    child: const Text('inner'),
                  ),
                ),
              ),
              child: const Text('open'),
            ),
          ),
        ),
      ),
    ));
    await tester.tap(find.byKey(const ValueKey('open')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));
    await tester.tap(find.byKey(const ValueKey('open_inner')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));
    expect(sheetBox(tester).color, SheetSceneSpec.base.fill);
  });
}
