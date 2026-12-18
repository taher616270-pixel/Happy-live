import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

Future<void> _font(String family, String path) async {
  final f = File(path);
  if (!f.existsSync()) return;
  final l = FontLoader(family)..addFont(Future.value(ByteData.view(f.readAsBytesSync().buffer)));
  await l.load();
}

Widget _host(Widget child, {TextDirection dir = TextDirection.ltr, ThemeChoice look = ThemeChoice.light}) {
  AppThemeMode.setForTest(look);
  return ScreenUtilInit(
    designSize: const Size(375, 812),
    builder: (_, __) => MaterialApp(
      debugShowCheckedModeBanner: false,
      theme: ThemeData(fontFamily: 'AppFont', brightness: look == ThemeChoice.dark ? Brightness.dark : Brightness.light),
      builder: (c, w) => Directionality(textDirection: dir, child: w!),
      home: Scaffold(body: child),
    ),
  );
}

Widget _card({bool mine = false, VoidCallback? onTap, bool picture = true, bool ar = false}) => AppLinkCard(
      title: ar ? 'عنوان الصفحة الطويل الذي يمتد على سطرين كاملين في الكارت' : 'A long page title that runs over two whole lines in the card',
      description: ar ? 'وصف الصفحة يظهر هنا في سطرين على الأكثر ثم يُقطع' : 'The page description shows here in two lines at most and then it is cut',
      domain: 'example.com',
      mine: mine,
      onTap: onTap,
      semanticLabel: 'Open link',
      image: picture ? const ColoredBox(color: Color(0xFF8B9DC3), child: Center(child: Icon(Icons.image))) : null,
    );

void main() {
  final out = Platform.environment['LINK_SHOTS_DIR'];
  final shots = out != null && out.isNotEmpty;
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(() async {
    if (!shots) return;
    await _font('AppFont', 'C:/Windows/Fonts/arial.ttf');
    await _font('Roboto', 'C:/Windows/Fonts/arial.ttf');
    await _font('MaterialIcons', 'C:/flutter/bin/cache/artifacts/material_fonts/materialicons-regular.otf');
    Directory(out).createSync(recursive: true);
  });
  tearDown(() => AppThemeMode.setForTest(ThemeChoice.light));

  testWidgets('card is 240 dp wide and picture 1.91:1 on a small and a tall screen (no scaling by height)', (tester) async {
    addTearDown(tester.view.reset);
    for (final size in const [Size(360, 640), Size(412, 915)]) {
      tester.view.physicalSize = size;
      tester.view.devicePixelRatio = 1;
      await tester.pumpWidget(_host(Align(alignment: Alignment.topLeft, child: _card())));
      await tester.pump();
      expect(tester.getSize(find.byKey(const ValueKey('link_card'))).width, 240);
      final img = tester.getSize(find.byKey(const ValueKey('link_card_image')));
      expect(img.width / img.height, closeTo(1.91, 0.01));
    }
  });

  testWidgets('the card has no gradient and takes its fill from the roles (mine over the accent)', (tester) async {
    await tester.pumpWidget(_host(Align(alignment: Alignment.topLeft, child: _card(mine: true))));
    final mat = tester.widget<Material>(find.descendant(of: find.byType(AppLinkCard), matching: find.byType(Material)).first);
    expect(mat.color, AppRole.shadow(0.2));
    final gradients = tester.widgetList<DecoratedBox>(find.descendant(of: find.byType(AppLinkCard), matching: find.byType(DecoratedBox)))
        .where((d) => d.decoration is BoxDecoration && (d.decoration as BoxDecoration).gradient != null);
    expect(gradients, isEmpty);
    await tester.pumpWidget(_host(Align(alignment: Alignment.topLeft, child: _card())));
    final other = tester.widget<Material>(find.descendant(of: find.byType(AppLinkCard), matching: find.byType(Material)).first);
    expect(other.color, AppRole.accent.withValues(alpha: 0.14));
  });

  testWidgets('tap reaches the caller and a card without picture or description draws only title and domain', (tester) async {
    var taps = 0;
    await tester.pumpWidget(_host(Align(
      alignment: Alignment.topLeft,
      child: AppLinkCard(title: 'T', domain: 'a.com', onTap: () => taps++),
    )));
    await tester.tap(find.byKey(const ValueKey('link_card')));
    expect(taps, 1);
    expect(find.byKey(const ValueKey('link_card_image')), findsNothing);
    expect(find.byKey(const ValueKey('link_card_description')), findsNothing);
  });

  testWidgets('preview bar: X cancels, falls back to a link icon, long title stays inside the bar', (tester) async {
    var closed = 0;
    await tester.pumpWidget(_host(Align(
      alignment: Alignment.bottomCenter,
      child: AppLinkPreviewBar(title: 'A very long title ' * 12, domain: 'example.com', closeLabel: 'Remove preview', onClose: () => closed++),
    )));
    expect(find.byIcon(Icons.link_rounded), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('link_preview_close')));
    expect(closed, 1);
    expect(find.byTooltip('Remove preview'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('ink reads over the card fill in light and dark', (tester) async {
    for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
      await tester.pumpWidget(_host(Align(alignment: Alignment.topLeft, child: _card(picture: false)), look: look));
      final t = tester.widget<Text>(find.byKey(const ValueKey('link_card_title')));
      final bg = Color.alphaBlend(AppRole.accent.withValues(alpha: 0.14), AppRole.surface);
      final a = t.style!.color!.computeLuminance(), b = bg.computeLuminance();
      expect((a > b ? a + 0.05 : b + 0.05) / (a > b ? b + 0.05 : a + 0.05), greaterThan(4.5));
    }
  });

  testWidgets('shots', (tester) async {
    if (!shots) return;
    tester.view.physicalSize = const Size(375, 700) * 2.75;
    tester.view.devicePixelRatio = 2.75;
    addTearDown(tester.view.reset);
    for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
      for (final rtl in [false, true]) {
        final key = GlobalKey();
        final c = TextEditingController();
        await tester.pumpWidget(RepaintBoundary(
          key: key,
          child: _host(
            SafeArea(
              child: Column(children: [
                const SizedBox(height: 12),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                  child: AppMessageShell(
                    mine: false,
                    time: '10:28',
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                      _card(ar: rtl),
                      const SizedBox(height: 6),
                      Text(rtl ? 'شوف الرابط ده https://example.com' : 'Look at this https://example.com'),
                    ]),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                  child: AppMessageShell(
                    mine: true,
                    time: '10:29',
                    status: AppMessageStatus.read,
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                      _card(mine: true, picture: false, ar: rtl),
                      const SizedBox(height: 6),
                      Text(rtl ? 'ده رابط تاني' : 'Another one'),
                    ]),
                  ),
                ),
                const Spacer(),
                Padding(
                  padding: const EdgeInsets.fromLTRB(8, 0, 8, 6),
                  child: AppLinkPreviewBar(
                    title: rtl ? 'عنوان الصفحة' : 'Page title',
                    domain: 'example.com',
                    closeLabel: 'Remove',
                    onClose: () {},
                    image: const ColoredBox(color: Color(0xFF8B9DC3)),
                  ),
                ),
                AppComposerBar(controller: c, hint: rtl ? 'اكتب رسالة' : 'Message', onSend: () {}, onMic: () {}, onCamera: () {}, onAttach: () {}),
              ]),
            ),
            dir: rtl ? TextDirection.rtl : TextDirection.ltr,
            look: look,
          ),
        ));
        await tester.pump(const Duration(milliseconds: 200));
        await tester.runAsync(() async {
          final b = key.currentContext!.findRenderObject()! as RenderRepaintBoundary;
          final img = await b.toImage(pixelRatio: 1);
          final bytes = (await img.toByteData(format: ui.ImageByteFormat.png))!;
          final name = 'kit_${rtl ? 'rtl' : 'ltr'}_${look == ThemeChoice.dark ? 'dark' : 'light'}.png';
          File('$out/$name').writeAsBytesSync(bytes.buffer.asUint8List());
        });
      }
    }
  });
}
