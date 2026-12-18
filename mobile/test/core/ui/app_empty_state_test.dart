import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// An empty list is quiet (no "Refresh" button: the screen refreshes by pulling down); a failed load keeps its retry.
void main() {
  setUpAll(() async {
    final loader = FontLoader('AppFont');
    for (final w in ['Regular', 'Medium', 'Bold']) {
      loader.addFont(Future.value(ByteData.view(File('assets/fonts/app/NotoSans-$w.ttf').readAsBytesSync().buffer)));
    }
    await loader.load();
  });

  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
      final tag = '${look.name} ${dir.name}';

      testWidgets('empty $tag: picture, title, no button', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        AppThemeMode.setForTest(look);
        await tester.pumpWidget(kitHost(const AppEmptyState(), dir: dir));
        expect(find.byType(AppButton), findsNothing);
        expect(find.text(StringManager.refresh), findsNothing);
        expect(find.byKey(const ValueKey('svg_empty')), findsOneWidget);
        expect(find.byKey(const ValueKey('quiet_disc')), findsOneWidget);
      });

      testWidgets('AppAsyncView empty $tag with a retry callback still has no button', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        AppThemeMode.setForTest(look);
        await tester.pumpWidget(kitHost(
          AppAsyncView(reqState: RequestState.empty, title: StringManager.homeEmptyTitle, subTitle: '', onTap: () {}, child: const SizedBox()),
          dir: dir,
        ));
        expect(find.byType(AppButton), findsNothing);
        expect(find.text(StringManager.homeEmptyTitle), findsOneWidget);
      });

      testWidgets('empty $tag with an explicit action shows exactly that button', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        AppThemeMode.setForTest(look);
        var taps = 0;
        await tester.pumpWidget(kitHost(AppEmptyState(actionLabel: 'Add the first post', onAction: () => taps++), dir: dir));
        expect(find.byType(AppButton), findsOneWidget);
        await tester.tap(find.byType(AppButton));
        expect(taps, 1);
      });

      testWidgets('error $tag: message and a Try again button; without a callback none', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        AppThemeMode.setForTest(look);
        var taps = 0;
        await tester.pumpWidget(kitHost(AppErrorView(onRetry: () => taps++), dir: dir));
        expect(find.byType(AppButton), findsOneWidget);
        expect(find.text(StringManager.tryAgain), findsOneWidget);
        expect(find.text(StringManager.someWrong), findsOneWidget);
        await tester.tap(find.byType(AppButton));
        expect(taps, 1);
        await tester.pumpWidget(kitHost(const AppErrorView(), dir: dir));
        expect(find.byType(AppButton), findsNothing);
      });
    }
  }

  for (final h in [200.0, 120.0, 60.0]) {
    testWidgets('a ${h.toInt()} tall sheet: the empty panel (with an action) and the error never overflow', (tester) async {
      for (final w in <Widget>[
        AppEmptyState(title: StringManager.homeEmptyTitle, message: StringManager.homeEmptySubtitle, actionLabel: 'Go', onAction: () {}),
        const AppEmptyState(icon: Icons.inbox_outlined, title: StringManager.homeEmptyTitle, message: StringManager.homeEmptySubtitle),
        AppErrorView(onRetry: () {}),
      ]) {
        await tester.pumpWidget(kitHost(SizedBox(height: h, child: w)));
        expect(tester.takeException(), isNull);
      }
    });
  }

  testWidgets('empty panel sits above the middle, not on it', (tester) async {
    await tester.pumpWidget(kitHost(const SizedBox.expand(child: AppEmptyState())));
    final c = tester.getCenter(find.byKey(const ValueKey('quiet_disc'))).dy;
    expect(c, lessThan(812 / 2 - 60));
  });

  final out = Platform.environment['EMPTY_SHOTS_DIR'];
  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
      for (final kind in ['empty', 'cta', 'error']) {
        testWidgets('shot $kind ${look.name} ${dir.name}', (tester) async {
          addTearDown(() => AppThemeMode.setForTest(null));
          tester.view.physicalSize = const Size(750, 1200);
          tester.view.devicePixelRatio = 2;
          addTearDown(tester.view.reset);
          AppThemeMode.setForTest(look);
          final key = GlobalKey();
          final Widget panel = switch (kind) {
            'empty' => const AppEmptyState(title: StringManager.homeEmptyTitle, message: StringManager.homeEmptySubtitle),
            'cta' => AppEmptyState(title: StringManager.homeEmptyTitle, message: StringManager.homeEmptySubtitle, actionLabel: StringManager.createAccount, onAction: () {}, primaryAction: true),
            _ => AppErrorView(onRetry: () {}),
          };
          await tester.pumpWidget(RepaintBoundary(key: key, child: kitHost(ColoredBox(color: AppRole.surface, child: SizedBox.expand(child: panel)), dir: dir, size: const Size(375, 600))));
          await tester.pumpAndSettle();
          await tester.runAsync(() async {
            final img = await (key.currentContext!.findRenderObject()! as RenderRepaintBoundary).toImage(pixelRatio: 2);
            final bytes = await img.toByteData(format: ui.ImageByteFormat.png);
            final png = bytes!.buffer.asUint8List();
            expect(png, isNotEmpty, reason: 'the panel draws');
            if (out != null) File('$out/${kind}_${look.name}_${dir.name}.png')..createSync(recursive: true)..writeAsBytesSync(png);
          });
        });
      }
    }
  }
}
