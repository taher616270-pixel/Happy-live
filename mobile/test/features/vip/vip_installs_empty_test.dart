import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_strings.dart';

import 'vip_screen_harness.dart';

/// The owner (11-05): a VIP installs with no level. The page of a server with none shows the kit's empty state (a title, one line, the way
/// back), never a buy button and never a crash, on the centre and on the store.
/// With VIP_SHOTS_DIR set (and VIP_I18N_ROOT for the Arabic a phone shows) it also writes the empty page, light and dark.
Future<void> _font(String family, String path) async {
  final f = File(path);
  if (!f.existsSync()) return;
  final l = FontLoader(family)..addFont(Future.value(ByteData.view(f.readAsBytesSync().buffer)));
  await l.load();
}

Future<void> _shot(WidgetTester tester, String file) async {
  await tester.runAsync(() async {
    final view = tester.binding.renderViews.first;
    final layer = view.debugLayer! as OffsetLayer;
    final img = await layer.toImage(view.paintBounds, pixelRatio: 1);
    final bytes = (await img.toByteData(format: ui.ImageByteFormat.png))!;
    File(file).writeAsBytesSync(bytes.buffer.asUint8List());
  });
}

void main() {
  late Directory hiveFolder;
  final out = Platform.environment['VIP_SHOTS_DIR'];
  final i18nRoot = Platform.environment['VIP_I18N_ROOT'];
  final arabic = i18nRoot != null && i18nRoot.isNotEmpty;

  setUpAll(() async {
    await _font('AppFont', 'C:/Windows/Fonts/arial.ttf');
    await _font('Roboto', 'C:/Windows/Fonts/arial.ttf');
    await _font('MaterialIcons', 'C:/flutter/bin/cache/artifacts/material_fonts/materialicons-regular.otf');
    hiveFolder = await initVipTestHive();
    if (arabic) await useVipArabic(i18nRoot);
    if (out != null && out.isNotEmpty) Directory(out).createSync(recursive: true);
  });
  tearDownAll(() async {
    await Hive.close();
    if (hiveFolder.existsSync()) hiveFolder.deleteSync(recursive: true);
  });
  tearDown(() async => GetIt.instance.reset());

  void registerEmpty() {
    final h = registerVipScreenBlocs();
    h.center.show(const VipStates(requestState: RequestState.empty, requestStateVipBag: RequestState.empty, vip: [], vipBag: []));
  }

  for (final dark in [false, true]) {
    final look = dark ? 'dark' : 'light';

    for (final screen in <String, Widget>{'centre': const VipCenterScreen(), 'store': const VipStoreScreen()}.entries) {
      testWidgets('$look: a server with no level shows the empty state on the ${screen.key}, the way back and nothing to buy', (t) async {
        registerEmpty();
        debugDisableShadows = false;
        try {
          await showVipScreen(t, screen.value, dark: dark, rtl: arabic, then: () async {
            expect(find.byType(AppEmptyState), findsOneWidget);
            expect(find.text(VipStrings.noLevels.tr()), findsWidgets);
            expect(find.text(VipStrings.noLevelsSub.tr()), findsOneWidget);
            expect(find.byIcon(Icons.arrow_back_ios), findsOneWidget, reason: 'the page still has its way back');
            expect(find.byType(TabBar), findsNothing, reason: 'no level, no tab');
            expect(find.byType(AppButton), findsNothing, reason: 'nothing to buy');
            expect(find.byType(AppEntryTile), findsNothing, reason: 'no doors to a store with nothing in it');
            await t.pump(const Duration(seconds: 1));
            if (out != null && out.isNotEmpty) {
              await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 300)));
              await t.pump();
              await _shot(t, '$out/${arabic ? 'ar_' : ''}empty_${screen.key}_$look.png');
            }
          });
        } finally {
          debugDisableShadows = true;
        }
      });
    }
  }
}
