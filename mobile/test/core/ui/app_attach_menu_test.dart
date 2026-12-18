import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

Widget _host(Widget bar, {required TextDirection dir, required GlobalKey shot}) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => RepaintBoundary(
        key: shot,
        child: MaterialApp(
          builder: (c, w) => Directionality(textDirection: dir, child: w!),
          home: Scaffold(body: const SizedBox(), bottomNavigationBar: bar),
        ),
      ),
    );

void main() {
  tearDown(() => AppThemeMode.setForTest(null));
  final shotsDir = Platform.environment['ATTACH_SHOTS'];

  for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
    for (final choice in [ThemeChoice.light, ThemeChoice.dark]) {
      testWidgets('attach panel opens right above the paperclip, start-aligned, named rows ($dir, $choice)', (tester) async {
        AppThemeMode.setForTest(choice);
        tester.view.physicalSize = const Size(375, 812);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        final shot = GlobalKey();
        final picked = <String>[];
        await tester.pumpWidget(_host(
          AppComposerBar(
            controller: TextEditingController(),
            onMic: () {},
            onCamera: () {},
            attachItems: [
              AppAttachItem(icon: Icons.photo_library, label: 'Gallery', keyName: 'gallery', onTap: () => picked.add('gallery')),
              AppAttachItem(icon: Icons.camera_alt, label: 'Camera', keyName: 'camera', onTap: () => picked.add('camera')),
              AppAttachItem(icon: Icons.videocam_outlined, label: 'Video', keyName: 'video', onTap: () => picked.add('video')),
            ],
          ),
          dir: dir,
          shot: shot,
        ));
        final clip = find.byKey(const ValueKey('composer_attach'));
        expect(find.byKey(const ValueKey('attach_panel')), findsNothing);
        await tester.tap(clip);
        await tester.pumpAndSettle();
        final panel = tester.getRect(find.byKey(const ValueKey('attach_panel')));
        final c = tester.getRect(clip);
        expect(panel.bottom, lessThanOrEqualTo(c.top));
        expect(c.top - panel.bottom, lessThan(16));
        if (dir == TextDirection.ltr) {
          expect((panel.left - c.left).abs(), lessThan(1));
        } else {
          expect((panel.right - c.right).abs(), lessThan(1));
        }
        expect(find.text('Gallery'), findsOneWidget);
        expect(find.text('Camera'), findsOneWidget);
        expect(find.text('Video'), findsOneWidget);
        if (shotsDir != null) {
          await tester.runAsync(() async {
            final b = shot.currentContext!.findRenderObject() as RenderRepaintBoundary;
            final img = await b.toImage(pixelRatio: 2);
            final bytes = (await img.toByteData(format: ui.ImageByteFormat.png))!;
            File('$shotsDir/attach_${dir.name}_${choice.name}.png').writeAsBytesSync(bytes.buffer.asUint8List());
          });
        }

        await tester.tap(find.byKey(const ValueKey('attach_scrim')), warnIfMissed: false);
        await tester.pumpAndSettle();
        expect(find.byKey(const ValueKey('attach_panel')), findsNothing);

        await tester.tap(clip);
        await tester.pumpAndSettle();
        await tester.tapAt(c.center);
        await tester.pumpAndSettle();
        expect(find.byKey(const ValueKey('attach_panel')), findsNothing);

        await tester.tap(clip);
        await tester.pumpAndSettle();
        await tester.tap(find.byKey(const ValueKey('attach_item_camera')));
        await tester.pumpAndSettle();
        expect(picked, ['camera']);
        expect(find.byKey(const ValueKey('attach_panel')), findsNothing);
      });
    }
  }
}
