import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/vip/vip_module.dart';
import 'package:get_it/get_it.dart';

/// A SCREENSHOT TOOL, not a regression test: does nothing unless VIP_ICON_SHOTS_DIR is set. Draws the VIP menu icon of every skin on a
/// light and a dark surface.
void main() {
  final out = Platform.environment['VIP_ICON_SHOTS_DIR'];
  tearDown(() async {
    profileMenuEntries.clear();
    await GetIt.instance.reset();
  });

  for (final dark in [false, true]) {
    testWidgets('vip menu icon ${dark ? 'dark' : 'light'}', (tester) async {
      if (out == null || out.isEmpty) return;
      VipModule().registerDependencies(GetIt.instance);
      final e = profileMenuEntries.visible().firstWhere((e) => e.id == vipMenuEntryId);
      tester.view.physicalSize = const Size(900, 300);
      tester.view.devicePixelRatio = 2.75;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(MaterialApp(
        theme: dark ? ThemeData.dark() : ThemeData.light(),
        home: Scaffold(
          body: Builder(
            builder: (c) => Row(mainAxisAlignment: MainAxisAlignment.spaceEvenly, children: [
              e.iconBuilder(c),
              for (final b in e.iconBuilders.values) b(c),
            ]),
          ),
        ),
      ));
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 500)));
      await tester.pump();
      await tester.runAsync(() async {
        Directory(out).createSync(recursive: true);
        final view = tester.binding.renderViews.first;
        final img = await (view.debugLayer! as OffsetLayer).toImage(view.paintBounds, pixelRatio: 1);
        final bytes = (await img.toByteData(format: ui.ImageByteFormat.png))!;
        File('$out/vip_menu_icon_${dark ? 'dark' : 'light'}.png').writeAsBytesSync(bytes.buffer.asUint8List());
      });
    });
  }
}
