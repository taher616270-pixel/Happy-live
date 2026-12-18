import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/index.dart';

import '../../core/ui/identity_roles.dart';

/// A theme names the tone of its scene sheet; the colour comes from the panel, so a theme writes no colour number of its own.
void main() {
  final roles = loadIdentities()['default']!;

  setUp(() {
    PanelColors.install({'light': roles['light'], 'dark': roles['dark']});
    AppThemeMode.setForTest(ThemeChoice.light);
  });
  tearDown(() => AppThemeMode.setForTest(null));

  test('deep is the cover black at 98%, night is the dark page card, base is the dark look card', () {
    expect(SheetSceneTone.deep.color.a, closeTo(0.98, 0.005));
    expect(SheetSceneTone.deep.color.withValues(alpha: 1), AppRole.coverBlack);
    expect(SheetSceneTone.night.color, AppRole.darkCard);
    expect(SheetSceneTone.base.color, AppRole.fixedDarkSurface);
  });

  test('a spec with a tone fills with it; a spec with no tone and no surface keeps the base fill; a surface still wins', () {
    expect(const SheetSceneSpec(tone: SheetSceneTone.deep).fill, SheetSceneTone.deep.color);
    expect(const SheetSceneSpec().fill, AppRole.fixedDarkSurface);
    expect(const SheetSceneSpec(surface: Color(0xFF123456), tone: SheetSceneTone.deep).fill, const Color(0xFF123456));
  });

  test('the three tones are three different fills', () {
    expect({SheetSceneTone.base.color, SheetSceneTone.deep.color, SheetSceneTone.night.color}.length, 3);
  });

  test('the barrier by name: none covers nothing, modal keeps the default, a colour still wins', () {
    expect(const SheetSceneSpec().barrierColor, isNull);
    expect(const SheetSceneSpec(barrierMode: SheetSceneBarrier.none).barrierColor, ColorManager.transparent);
    expect(const SheetSceneSpec(barrier: Color(0x66000000), barrierMode: SheetSceneBarrier.none).barrierColor, const Color(0x66000000));
  });

  testWidgets('a sheet opened over a scene wears the tone and the barrier of its look: the modal barrier is clear, the sheet is the deep tone', (tester) async {
    addTearDown(() {
      Look.reset();
      lookRegistry.clear();
    });
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (_) async => null);
    addTearDown(() => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
    lookRegistry.register(const LookRegistration<SheetSceneSpec>(
      point: sheetScenePoint,
      look: 'tone_test',
      value: SheetSceneSpec(tone: SheetSceneTone.deep, barrierMode: SheetSceneBarrier.none, radius: 12, handle: false, header: false),
    ));
    Look.apply({sheetScenePoint: 'tone_test'});
    tester.view.physicalSize = const Size(360, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(360, 640),
      builder: (_, __) => MaterialApp(
        home: AppScene(
          child: Builder(
            builder: (context) => Scaffold(
              body: TextButton(
                key: const ValueKey('open'),
                onPressed: () => showAppBottomSheet<void>(context, child: const SizedBox(height: 120, child: Text('content'))),
                child: const Text('open'),
              ),
            ),
          ),
        ),
      ),
    ));
    await tester.tap(find.byKey(const ValueKey('open')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));
    expect(ModalRoute.of(tester.element(find.byType(AppBottomSheet)))!.barrierColor, ColorManager.transparent);
    final box = tester
        .widgetList<Container>(find.descendant(of: find.byType(AppBottomSheet), matching: find.byType(Container)))
        .map((c) => c.decoration)
        .whereType<BoxDecoration>()
        .firstWhere((d) => d.borderRadius is BorderRadius && d.color != null && (d.borderRadius! as BorderRadius).topLeft.x > 5);
    expect(box.color, SheetSceneTone.deep.color);
  });
}
