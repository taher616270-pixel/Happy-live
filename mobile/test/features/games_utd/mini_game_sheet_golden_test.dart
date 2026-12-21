// Goldens of mini game mode on a 375 x 812 phone, light and dark, English and Arabic. The screen under the sheet is a
// stand-in, and the game shows its loading screen. The Arabic is the server's own (I18N_SERVER_REPO names the backend
// checkout); without it the Arabic goldens are skipped.

import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart' show Hive, KeysManager;
import 'package:general/src/features/games_utd/web_view/mini_game_sheet.dart';

import '../../support/golden_fonts.dart';
import '../../support/translation_files.dart';
import '../games/games_walk_harness.dart';
import 'support/fake_game_web.dart';

/// A stand-in for a voice room: a title bar, two rows of seats, chat lines and a bottom bar.
class _RoomLike extends StatelessWidget {
  const _RoomLike({this.arabic = false});
  final bool arabic;

  static const _ink = Color(0xFFFFFFFF);
  static const _soft = Color(0x33FFFFFF);

  Widget _seat(int n) => Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 52,
            height: 52,
            decoration: BoxDecoration(shape: BoxShape.circle, color: _soft, border: Border.all(color: const Color(0x66FFFFFF))),
            child: const Icon(Icons.mic_none, color: _ink, size: 22),
          ),
          const SizedBox(height: 4),
          Text('$n', style: const TextStyle(color: _ink, fontSize: 11)),
        ],
      );

  Widget _line(String who, String text) => Container(
        margin: const EdgeInsets.only(bottom: 6),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
        decoration: BoxDecoration(color: const Color(0x26000000), borderRadius: BorderRadius.circular(12)),
        child: Text('$who: $text', style: const TextStyle(color: _ink, fontSize: 12)),
      );

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: DecoratedBox(
        decoration: const BoxDecoration(
          gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [Color(0xFF3B1D6E), Color(0xFF1B0F33)]),
        ),
        child: SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Row(children: [
                  CircleAvatar(radius: 16, backgroundColor: _soft),
                  SizedBox(width: 8),
                  Text('Sara · 1234567', style: TextStyle(color: _ink, fontSize: 14, fontWeight: FontWeight.w600)),
                  Spacer(),
                  Icon(Icons.share_outlined, color: _ink, size: 20),
                  SizedBox(width: 12),
                  Icon(Icons.power_settings_new, color: _ink, size: 20),
                ]),
                const SizedBox(height: 16),
                Row(mainAxisAlignment: MainAxisAlignment.spaceAround, children: [for (var i = 1; i <= 5; i++) _seat(i)]),
                const SizedBox(height: 10),
                Row(mainAxisAlignment: MainAxisAlignment.spaceAround, children: [for (var i = 6; i <= 10; i++) _seat(i)]),
                const SizedBox(height: 14),
                if (arabic) ...[
                  _line('عمر', 'أهلًا بالكل'),
                  _line('لينا', 'مين يلعب؟'),
                  _line('سارة', 'هفتح لودو'),
                ] else ...[
                  _line('Omar', 'hello everyone'),
                  _line('Lina', 'who wants to play?'),
                  _line('Sara', 'opening Ludo now'),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

void main() {
  final repo = Platform.environment['I18N_SERVER_REPO'] ?? '';

  setUpAll(() async => loadGoldenFonts());
  setUp(() {
    walkSetUp();
    installFakeGameWeb();
    answers['POST /all-games1/update-game'] = envelope(null);
    answers['GET /users/stop-play'] = envelope(null);
  });
  tearDown(walkTearDown);

  for (final dark in [false, true]) {
    for (final rtl in [false, true]) {
      final name = 'mini_game_sheet_${dark ? 'dark' : 'light'}_${rtl ? 'ar' : 'en'}';
      testWidgets('$name: the game sheet at the bottom, the screen above it in sight', (tester) async {
        if (rtl && repo.isEmpty) return;
        final arabic = rtl ? translationsOf('ar', serverRepo: repo) : const <String, dynamic>{};
        await tester.runAsync(() async {
          final box = await Hive.openBox(KeysManager.USER_BOX);
          await box.put(KeysManager.LANG_CODE_KEY, rtl ? 'ar' : 'en');
        });
        final language = Locale(rtl ? 'ar' : 'en');
        final texts = Translations(arabic);
        Localization.load(language, translations: texts);
        await pumpWalk(tester, _RoomLike(arabic: rtl), dark: dark, rtl: rtl, arabic: arabic);
        Localization.load(language, translations: texts);
        tester.view.physicalSize = const Size(375, 812);
        tester.view.devicePixelRatio = 1;
        await tester.pump();
        Places.call('games.launch', {
          'context': tester.element(find.byType(_RoomLike)),
          'url': 'https://games.example/ludo-mini?x=1',
          'gameId': 7,
          'mini': true,
        });
        await settle(tester);
        // Pictures paint only after real time passes.
        await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 800)));
        await tester.pump();
        expect(find.byType(MiniGameSheet), findsOneWidget);
        await expectLater(find.byType(ScreenUtilInit), matchesGoldenFile('goldens/$name.png'));
        await tester.pumpWidget(const SizedBox());
        await settle(tester);
      });
    }
  }
}
