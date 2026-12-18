import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// A failed request with no message of its own says two different things, and its ink reads on the surface it sits on.
void main() {
  setUpAll(() async {
    final loader = FontLoader('AppFont');
    for (final w in ['Regular', 'Medium', 'Bold']) {
      loader.addFont(Future.value(ByteData.view(File('assets/fonts/app/NotoSans-$w.ttf').readAsBytesSync().buffer)));
    }
    await loader.load();
  });

  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    for (final pinned in [false, true]) {
      testWidgets('AppErrorView ${look.name} ${pinned ? 'pinned' : 'plain'}: title and message differ, both read 4.5:1', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        AppThemeMode.setForTest(look);
        await tester.pumpWidget(kitHost(AppErrorView(accentColor: pinned ? const Color(0xFFFFC107) : null)));
        final texts = tester.widgetList<Text>(find.byType(Text)).toList();
        expect(texts, hasLength(2));
        expect(texts.last.data, StringManager.couldNotLoad, reason: 'the default message is its own sentence, not the title again');
        expect(texts.last.data, isNot(StringManager.someThingWrong));
        for (final t in texts) {
          expect(contrast(t.style!.color!, AppRole.surface), greaterThanOrEqualTo(4.5),
              reason: '"${t.data}" ink ${t.style!.color!.toARGB32().toRadixString(16)} on ${AppRole.surface.toARGB32().toRadixString(16)}');
        }
      });
    }
  }

  final dir = Platform.environment['ERR_SHOTS_DIR'];
  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    for (final pinned in [false, true]) {
      testWidgets('shot ${look.name} ${pinned ? 'pinned' : 'plain'}', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        tester.view.physicalSize = const Size(375, 400);
        tester.view.devicePixelRatio = 2;
        addTearDown(tester.view.reset);
        AppThemeMode.setForTest(look);
        final key = GlobalKey();
        await tester.pumpWidget(RepaintBoundary(key: key, child: kitHost(ColoredBox(color: AppRole.surface, child: SizedBox.expand(child: AppErrorView(accentColor: pinned ? const Color(0xFFFFC107) : null, onRetry: () {}))), size: const Size(375, 400))));
        await tester.pumpAndSettle();
        await tester.runAsync(() async {
          final img = await (key.currentContext!.findRenderObject()! as RenderRepaintBoundary).toImage(pixelRatio: 2);
          final bytes = await img.toByteData(format: ui.ImageByteFormat.png);
          final png = bytes!.buffer.asUint8List();
          expect(png, isNotEmpty, reason: 'the error view draws');
          if (dir != null) File('$dir/error_${look.name}_${pinned ? 'pinned' : 'plain'}.png')..createSync(recursive: true)..writeAsBytesSync(png);
        });
      });
    }
  }
}
