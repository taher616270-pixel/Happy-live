// The unit card as pictures kept in `goldens/` and compared pixel for pixel: English and Arabic, light and dark, 390 wide.
// The Arabic is test/features/targets/fixtures/targets_ar.json (the lines of the server's Modules/Targets/Resources/i18n/app/ar.json). Fonts are the same on every machine (test/support/golden_fonts.dart).
// Make or renew them with: flutter test test/features/targets/unit_target_card_goldens_test.dart --update-goldens
import 'dart:convert';
import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency_assets.dart';
import 'package:general/src/features/targets/domain/unit_target_stats_entity.dart';
import 'package:general/src/features/targets/view/unit_target_stats_card.dart';

import '../../support/golden_fonts.dart';

const _stats = UnitTargetStatsEntity(
  unitDiamonds: 10000,
  hostAmountPerUnit: '1.0000',
  today: UnitTargetWindowEntity(diamonds: 25400, units: 2, dollars: '2.0000'),
  week: UnitTargetWindowEntity(diamonds: 164200, units: 16, dollars: '16.0000'),
  month: UnitTargetWindowEntity(diamonds: 702500, units: 70, dollars: '70.0000'),
);

const _empty = UnitTargetStatsEntity(
  unitDiamonds: 10000,
  hostAmountPerUnit: '1.0000',
  today: UnitTargetWindowEntity(diamonds: 0, units: 0, dollars: '0.0000'),
  week: UnitTargetWindowEntity(diamonds: 0, units: 0, dollars: '0.0000'),
  month: UnitTargetWindowEntity(diamonds: 0, units: 0, dollars: '0.0000'),
);

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory tmp;
  late Map<String, dynamic> arabic;

  setUpAll(() async {
    await loadGoldenFonts();
    arabic = jsonDecode(File('test/features/targets/fixtures/targets_ar.json').readAsStringSync()) as Map<String, dynamic>;
    tmp = Directory.systemTemp.createTempSync('targets_goldens');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      tmp.deleteSync(recursive: true);
    } on FileSystemException {
      // the OS cleans its temp folder
    }
  });

  tearDown(() => AppThemeMode.setForTest(null));

  for (final language in ['en', 'ar']) {
    for (final theme in [ThemeChoice.light, ThemeChoice.dark]) {
      for (final (name, stats) in [('unit_card', _stats), ('unit_card_empty', _empty)]) {
        testWidgets('$name ${theme.name} $language', (tester) async {
          Localization.load(Locale(language), translations: Translations(language == 'ar' ? arabic : <String, dynamic>{}));
          await tester.runAsync(() => Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, language));
          AppThemeMode.setForTest(theme);
          ConstantsManager.colorsNotifier.value++;
          tester.view.physicalSize = const Size(390, 320);
          tester.view.devicePixelRatio = 1;
          addTearDown(tester.view.reset);
          final key = GlobalKey();
          await tester.pumpWidget(
            RepaintBoundary(
              key: key,
              child: ScreenUtilInit(
                designSize: const Size(390, 320),
                builder: (_, __) => MaterialApp(
                  debugShowCheckedModeBanner: false,
                  theme: goldenTheme(ThemeData(fontFamily: 'AppFont')),
                  builder: (context, c) => Directionality(
                    textDirection: language == 'ar' ? TextDirection.rtl : TextDirection.ltr,
                    child: DefaultTextStyle.merge(style: const TextStyle(fontFamily: 'AppFont', fontFamilyFallback: ['NotoSansArabic']), child: c!),
                  ),
                  home: AppScaffold(
                    showAppBar: false,
                    body: SingleChildScrollView(child: Padding(padding: const EdgeInsets.only(top: 16), child: UnitTargetStatsCard(stats: stats))),
                  ),
                ),
              ),
            ),
          );
          final context = tester.element(find.byType(UnitTargetStatsCard));
          await tester.runAsync(() => Future.wait([
                precacheImage(AssetImage(AgencyAssets.agencydiamond), context),
                precacheImage(AssetImage(AgencyAssets.dollar1), context),
              ]));
          for (var i = 0; i < 4; i++) {
            await tester.pump(const Duration(milliseconds: 100));
          }
          await expectLater(find.byKey(key), matchesGoldenFile('goldens/${name}_${theme.name}_$language.png'));
        });
      }
    }
  }
}
